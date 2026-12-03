<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_editorial_entity_version\Functional;

use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\oe_editorial_corporate_workflow\Traits\CorporateWorkflowUiTrait;
use OpenEuropa\TestingUtilities\Traits\CachedDatabaseInstallTrait;

/**
 * Tests the node version changes when moderating content through the UI.
 */
class NodeVersionWorkflowTest extends BrowserTestBase {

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
   * Tests the version field value changes based on the workflow transitions.
   */
  public function testVersionChangesOnTransitions(): void {
    $user = $this->createEditorialUser([
      'oe_author',
      'oe_reviewer',
      'oe_validator',
    ]);
    // When the node is created, it already gets the version 0.1.0.
    $node = $this->drupalCreateNode([
      'type' => 'oe_workflow_demo',
      'title' => 'Workflow node',
      'moderation_state' => 'draft',
      'uid' => $user->id(),
    ]);
    $this->drupalLogin($user);
    $this->drupalGet($node->toUrl());

    // Create a new Draft revision without changing the content.
    $this->clickLink('Edit draft');
    $this->submitForm([], 'Save');
    $this->assertNodeVersion($node, 0, 1, 0);

    // Create a new Draft revision by changing the content.
    $this->clickLink('Edit draft');
    $this->submitForm(['title[0][value]' => 'Workflow node 1'], 'Save');
    $this->assertNodeVersion($node, 0, 2, 0);

    // Set to Needs Review and move back to Draft without changes.
    $this->submitForm(['new_state' => 'needs_review'], 'Apply');
    $this->assertNodeVersion($node, 0, 2, 0);
    $this->submitForm(['new_state' => 'draft'], 'Apply');
    $this->assertNodeVersion($node, 0, 2, 0);

    // Set to Request Validation and move back to Draft by changing the
    // content.
    $this->submitForm(['new_state' => 'request_validation'], 'Apply');
    $this->assertNodeVersion($node, 0, 2, 0);
    $this->clickLink('Edit draft');
    $this->submitForm(['title[0][value]' => 'Workflow node 2'], 'Save');
    $this->assertNodeVersion($node, 0, 3, 0);

    // Set to Validated.
    $this->submitForm(['new_state' => 'validated'], 'Apply');
    $this->assertNodeVersion($node, 1, 0, 0);

    // Set to Draft by making a change.
    $this->clickLink('Edit draft');
    $this->submitForm(['title[0][value]' => 'Workflow node 3'], 'Save');
    $this->assertNodeVersion($node, 1, 1, 0);

    // Set back to Validated.
    $this->submitForm(['new_state' => 'validated'], 'Apply');
    $this->assertNodeVersion($node, 2, 0, 0);

    // Set to Draft without making a change. It should increase the minor
    // even if no change was made.
    $this->clickLink('Edit draft');
    $this->submitForm([], 'Save');
    $this->assertNodeVersion($node, 2, 1, 0);

    // Set back to Validated.
    $this->submitForm(['new_state' => 'validated'], 'Apply');
    $this->assertNodeVersion($node, 3, 0, 0);

    // Set to Published and back to Draft.
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->clickLink('New draft');
    $this->submitForm([], 'Save');
    $this->assertNodeVersion($node, 3, 1, 0);

    // Set to Published.
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->assertNodeVersion($node, 4, 0, 0);

    // Unpublish the node by archiving it.
    $this->clickLink('Unpublish');
    $this->submitForm(['unpublish_state' => 'archived'], 'Unpublish');
    $this->assertNodeVersion($node, 4, 1, 0);

    // Publish again.
    $this->submitForm(['new_state' => 'published'], 'Apply');
    $this->assertNodeVersion($node, 5, 0, 0);

    // Unpublish using the Expired state.
    $this->clickLink('Unpublish');
    $this->submitForm(['unpublish_state' => 'expired'], 'Unpublish');
    $this->assertNodeVersion($node, 5, 1, 0);
  }

  /**
   * Asserts the version of the latest revision of a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param int $major
   *   The expected major number.
   * @param int $minor
   *   The expected minor number.
   * @param int $patch
   *   The expected patch number.
   */
  protected function assertNodeVersion(NodeInterface $node, int $major, int $minor, int $patch): void {
    /** @var \Drupal\node\NodeStorageInterface $storage */
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache([$node->id()]);
    $revision = $storage->loadRevision($storage->getLatestRevisionId($node->id()));

    $this->assertEquals([
      'major' => $major,
      'minor' => $minor,
      'patch' => $patch,
    ], [
      'major' => (int) $revision->get('version')->major,
      'minor' => (int) $revision->get('version')->minor,
      'patch' => (int) $revision->get('version')->patch,
    ]);
  }

}
