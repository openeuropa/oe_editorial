<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_editorial_corporate_workflow\Functional;

use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\oe_editorial_corporate_workflow\Traits\CorporateWorkflowUiTrait;
use OpenEuropa\TestingUtilities\Traits\CachedDatabaseInstallTrait;

/**
 * Tests the corporate editorial workflow through the UI.
 */
class CorporateEditorialWorkflowTest extends BrowserTestBase {

  use CachedDatabaseInstallTrait;
  use CorporateWorkflowUiTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'entity_version',
    'field',
    'node',
    'oe_editorial',
    'oe_editorial_corporate_workflow',
    'oe_editorial_corporate_workflow_test',
    'oe_editorial_entity_version',
    'oe_editorial_unpublish_test',
    'oe_editorial_workflow_demo',
    'oe_link_lists',
    'oe_link_lists_test',
    'options',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->cacheDbInstall = TRUE;
    parent::setUp();

    $this->prepareWorkflowUi();
  }

  /**
   * Tests that an Author can create a Draft and send it to Needs Review.
   */
  public function testAuthorCreatesDraftAndRequestsReview(): void {
    $this->drupalLogin($this->createEditorialUser(['oe_author']));

    $this->drupalGet('node/add/oe_workflow_demo');
    // The moderation state selection is not visible on edit forms.
    $this->assertSession()->pageTextNotContains('Save as');
    $this->submitForm(['title[0][value]' => 'Workflow demo'], 'Save');

    // The content is created and it is not published.
    $node = $this->drupalGetNodeByTitle('Workflow demo');
    $this->assertFalse($node->isPublished());

    $this->drupalGet($node->toUrl());
    $this->assertCurrentWorkflowState('Draft');
    // The only available next state is Needs Review.
    $this->assertSelectOptions('Change to', ['Needs Review']);

    // After setting it to Needs Review the Author can edit the node but only
    // to draft.
    $this->submitForm(['new_state' => 'needs_review'], 'Apply');
    $this->assertSession()->linkExists('Edit draft');
    $this->clickLink('Edit draft');
    $this->assertSession()->pageTextNotContains('Change to');
    $this->clickLink('View draft');
    $this->assertSelectOptions('Change to', ['Draft']);

    // The Author can see the node revisions.
    $this->clickLink('Revisions');
    $this->assertSession()->pageTextContains('Revisions for Workflow demo');
  }

  /**
   * Tests that a Reviewer can send content to Draft or Request Validation.
   */
  public function testReviewerTransitions(): void {
    $user = $this->createEditorialUser(['oe_reviewer']);
    $node = $this->createDemoNode('needs_review', (int) $user->id());
    $this->drupalLogin($user);

    $this->drupalGet($node->toUrl());
    // The current state is Needs Review and the Reviewer can't edit.
    $this->assertSession()->linkNotExists('Edit draft');
    $this->assertCurrentWorkflowState('Needs Review');
    $this->assertSelectOptions('Change to', [
      'Draft',
      'Request Validation',
    ]);

    // After Request Validation there is no moderation access anymore.
    $this->submitForm(['new_state' => 'request_validation'], 'Apply');
    $this->assertSession()->pageTextNotContains('Change to');
  }

  /**
   * Tests that a Validator can move content to any following state.
   */
  public function testValidatorTransitions(): void {
    $user = $this->createEditorialUser(['oe_validator']);
    $node = $this->createDemoNode('request_validation', (int) $user->id());
    $this->drupalLogin($user);

    $this->drupalGet($node->toUrl());
    // The current state is Request Validation and the Validator can't edit.
    $this->assertSession()->linkNotExists('Edit draft');
    $this->assertCurrentWorkflowState('Request Validation');
    $this->assertSelectOptions('Change to', [
      'Draft',
      'Needs Review',
      'Validated',
      'Published',
      'Archived',
      'Expired',
    ]);

    // Publishing goes through the batch of intermediary transitions.
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->assertSession()->linkNotExists('New draft');
    $this->assertSession()->pageTextNotContains('Change to');
  }

  /**
   * Tests that an Author can publish validated content and create new drafts.
   */
  public function testAuthorPublishesAndCreatesNewDraft(): void {
    $user = $this->createEditorialUser(['oe_author']);
    $this->drupalLogin($user);

    // An Author can publish a Validated node.
    $node = $this->createDemoNode('validated', (int) $user->id());
    $this->assertFalse($node->isPublished());
    $this->drupalGet($node->toUrl());
    $this->assertSelectOptions('Change to', [
      'Draft',
      'Published',
    ]);
    $this->submitForm(['new_state' => 'published'], 'Apply');
    // After Publish the workflow can be restarted.
    $this->assertSession()->linkExists('New draft');
    $this->assertTrue($this->loadNode($node)->isPublished());

    // An Author can create a new draft for published content. When the node
    // has only a published revision, the "New draft" tab is shown and when it
    // has a new draft after the published revision, "Edit draft" is shown.
    $node = $this->createDemoNode('published', (int) $user->id(), 'Workflow node published');
    $this->assertTrue($node->isPublished());
    $this->drupalGet($node->toUrl());
    $this->assertSession()->linkNotExists('Edit draft');
    $this->clickLink('New draft');
    $this->submitForm([], 'Save');
    $this->assertSession()->linkExists('Edit draft');
    $this->assertSession()->linkNotExists('New draft');
    // The node stays published.
    $this->assertTrue($this->loadNode($node)->isPublished());
  }

  /**
   * Tests that a user with all the roles can use all the transitions.
   *
   * The user cannot revert or delete revisions.
   */
  public function testCombinedRolesTransitions(): void {
    $this->drupalLogin($this->createEditorialUser([
      'oe_author',
      'oe_reviewer',
      'oe_validator',
    ]));

    $this->drupalGet('node/add/oe_workflow_demo');
    $this->submitForm(['title[0][value]' => 'Workflow demo'], 'Save');

    // Needs Review is the selected item.
    $this->submitForm([], 'Apply');
    $this->assertSession()->linkExists('Edit draft');
    $this->assertCurrentWorkflowState('Needs Review');
    // Request Validation is the selected item.
    $this->submitForm([], 'Apply');
    $this->assertSession()->linkExists('Edit draft');
    $this->assertCurrentWorkflowState('Request Validation');
    // Validated is the selected item.
    $this->submitForm([], 'Apply');
    $this->assertSession()->linkExists('Edit draft');
    $this->assertCurrentWorkflowState('Validated');
    // Published is the selected item.
    $this->submitForm([], 'Apply');
    $this->assertSession()->linkNotExists('Edit draft');
    $this->assertSession()->linkExists('View published');

    // The user cannot revert or delete revisions.
    $this->clickLink('Revisions');
    $this->assertSession()->linkNotExists('Revert');
    $this->assertSession()->linkNotExists('Delete');
  }

  /**
   * Tests publishing directly with shortcuts and unpublishing to Archived.
   */
  public function testCombinedRolesPublishAndArchive(): void {
    $this->drupalLogin($this->createEditorialUser([
      'oe_author',
      'oe_reviewer',
      'oe_validator',
    ]));

    $this->drupalGet('node/add/oe_workflow_demo');
    $this->submitForm(['title[0][value]' => 'Workflow demo'], 'Save');
    $this->assertSession()->linkExists('Edit draft');
    $this->assertSelectOptions('Change to', [
      'Needs Review',
      'Request Validation',
      'Validated',
      'Published',
      'Archived',
      'Expired',
    ]);

    // Publish the node directly.
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->assertSession()->pageTextNotContains('Edit draft');
    $this->assertSession()->pageTextContains('View published');

    // The revisions are created for intermediary states when shortcuts are
    // used.
    $node = $this->drupalGetNodeByTitle('Workflow demo', TRUE);
    $this->assertRevisionStates($node, [
      'Draft',
      'Needs Review',
      'Request Validation',
      'Validated',
      'Published',
    ]);

    // Move the node into Archived state that is unpublished as well.
    $this->clickLink('Unpublish');
    $this->assertSelectOptions('Select the unpublishing state', [
      'Archived',
      'Expired',
    ]);
    $this->submitForm(['unpublish_state' => 'archived'], 'Unpublish');
    $this->assertSession()->pageTextContains('The content Workflow demo has been unpublished.');
    $this->assertSession()->pageTextNotContains('View published');
    $this->assertCurrentWorkflowState('Archived');
    $this->assertSelectOptions('Change to', [
      'Draft',
      'Needs Review',
      'Request Validation',
      'Validated',
      'Published',
      'Expired',
    ]);
  }

  /**
   * Tests that an Author and Validator can unpublish published content.
   */
  public function testAuthorValidatorUnpublish(): void {
    $user = $this->createEditorialUser(['oe_author', 'oe_validator']);
    $node = $this->createDemoNode('published', (int) $user->id());
    $this->drupalLogin($user);

    $this->drupalGet($node->toUrl());
    $this->clickLink('Unpublish');
    $this->assertSelectOptions('Select the unpublishing state', [
      'Archived',
      'Expired',
    ]);
    $this->submitForm(['unpublish_state' => 'archived'], 'Unpublish');
    $this->assertSession()->pageTextContains('The content Workflow node has been unpublished.');
    $this->assertSession()->pageTextNotContains('View published');
    $this->assertCurrentWorkflowState('Archived');
    // As an Author and Validator, the Reviewer transitions can't be skipped.
    $this->assertSelectOptions('Change to', [
      'Draft',
      'Needs Review',
    ]);
  }

  /**
   * Tests the node tabs.
   *
   * No editorial role can delete content and the node has a "View published"
   * or "View draft" tab instead of the "View" tab.
   */
  public function testNodeTabs(): void {
    // Permission to delete content is not given to any editorial role.
    $user = $this->createEditorialUser([
      'oe_author',
      'oe_reviewer',
      'oe_validator',
    ]);
    $node = $this->createDemoNode('draft', (int) $user->id());
    $this->drupalLogin($user);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->pageTextNotContains('Delete');

    // The view tab label depends on the published state of the node.
    $user = $this->createEditorialUser(['oe_author', 'oe_validator']);
    $node = $this->createDemoNode('validated', (int) $user->id(), 'Workflow node validated');
    $this->drupalLogin($user);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->pageTextContains('View draft');
    $this->assertSession()->pageTextNotContains('View published');
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->assertSession()->pageTextContains('View published');
    $this->assertSession()->pageTextNotContains('View draft');
  }

  /**
   * Creates a demo node in a given moderation state.
   *
   * @param string $state
   *   The moderation state.
   * @param int $uid
   *   The author ID.
   * @param string $title
   *   The node title.
   *
   * @return \Drupal\node\NodeInterface
   *   The node.
   */
  protected function createDemoNode(string $state, int $uid, string $title = 'Workflow node'): NodeInterface {
    return $this->drupalCreateNode([
      'type' => 'oe_workflow_demo',
      'title' => $title,
      'moderation_state' => $state,
      'uid' => $uid,
    ]);
  }

  /**
   * Reloads a node from the storage.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   *
   * @return \Drupal\node\NodeInterface
   *   The reloaded default revision of the node.
   */
  protected function loadNode(NodeInterface $node): NodeInterface {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache([$node->id()]);

    return $storage->load($node->id());
  }

  /**
   * Asserts the moderation states of all the revisions of a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param array $expected_states
   *   The expected state labels, in revision order.
   */
  protected function assertRevisionStates(NodeInterface $node, array $expected_states): void {
    /** @var \Drupal\node\NodeStorageInterface $storage */
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    /** @var \Drupal\workflows\WorkflowTypeInterface $workflow_plugin */
    $workflow_plugin = \Drupal::service('content_moderation.moderation_information')
      ->getWorkflowForEntity($node)
      ->getTypePlugin();

    $revision_ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->allRevisions()
      ->condition('nid', $node->id())
      ->sort('vid')
      ->execute();

    $states = [];
    foreach (array_keys($revision_ids) as $revision_id) {
      $revision = $storage->loadRevision($revision_id);
      $states[] = $workflow_plugin->getState($revision->get('moderation_state')->value)->label();
    }

    $this->assertEquals($expected_states, $states);
  }

}
