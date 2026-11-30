<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_editorial_content_lock\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\oe_editorial_corporate_workflow\Traits\CorporateWorkflowUiTrait;
use OpenEuropa\TestingUtilities\Traits\CachedDatabaseInstallTrait;

/**
 * Tests the content lock on corporate workflow content.
 */
class ContentLockTest extends BrowserTestBase {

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

    // The module is installed here rather than in $modules so that this test
    // shares the cached installation of the other editorial tests.
    $this->container->get('module_installer')->install(['oe_editorial_content_lock']);
    $this->rebuildContainer();

    $this->prepareWorkflowUi();
  }

  /**
   * Tests that a locked node cannot be edited until the lock is broken.
   */
  public function testContentLock(): void {
    $author = $this->createEditorialUser(['oe_author']);
    $node = $this->drupalCreateNode([
      'type' => 'oe_workflow_demo',
      'title' => 'Demo site',
      'moderation_state' => 'draft',
      'uid' => $author->id(),
    ]);

    // The content gets locked when the author starts editing it.
    $this->drupalLogin($author);
    $this->drupalGet($node->toUrl());
    $this->clickLink('Edit draft');
    $this->assertSession()->pageTextContains('This content is now locked against simultaneous editing. This content will remain locked if you navigate away from this page without saving or unlocking it.');

    // Another user can't edit it. The user also needs the Author role to be
    // able to save the node in the Draft state.
    $this->drupalLogin($this->createEditorialUser(['oe_author'], [
      'bypass node access',
      'break content lock',
    ]));
    $this->drupalGet($node->toUrl());
    $this->clickLink('Edit draft');
    $this->assertTrue($this->assertSession()->buttonExists('Save')->hasAttribute('disabled'));

    // After breaking the lock the content can be saved.
    $this->clickLink('Break the lock');
    $this->submitForm([], 'Confirm break lock');
    $this->assertSession()->pageTextContains('Unlocked. Anyone can now edit this content.');
    $this->assertFalse($this->assertSession()->buttonExists('Save')->hasAttribute('disabled'));
    $this->submitForm([], 'Save');
    $this->assertSession()->pageTextContains('Demo Demo site has been updated.');
  }

  /**
   * {@inheritdoc}
   *
   * Content locks are released on user logout, so instead of logging out we
   * only reset the session.
   *
   * @see \Drupal\Tests\content_lock\Tools\LogoutTrait
   */
  protected function drupalLogout() {
    $this->getSession()->setCookie(\Drupal::service('session_configuration')->getOptions(\Drupal::request())['name']);
    $this->drupalResetSession();
  }

}
