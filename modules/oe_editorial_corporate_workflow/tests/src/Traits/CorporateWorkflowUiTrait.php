<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_editorial_corporate_workflow\Traits;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\user\UserInterface;

/**
 * Helpers for testing the corporate workflow through the UI.
 */
trait CorporateWorkflowUiTrait {

  /**
   * Prepares the site for testing the workflow UI on the demo content type.
   *
   * Places the local tasks block so the node tabs are rendered and shows the
   * content moderation control on the demo node view display.
   */
  protected function prepareWorkflowUi(): void {
    $this->drupalPlaceBlock('local_tasks_block');

    $display = EntityViewDisplay::load('node.oe_workflow_demo.default');
    if (!$display) {
      $display = EntityViewDisplay::create([
        'targetEntityType' => 'node',
        'bundle' => 'oe_workflow_demo',
        'mode' => 'default',
      ])->setStatus(TRUE);
    }
    $display->setComponent('content_moderation_control');
    $display->save();
  }

  /**
   * Creates a user with the given editorial roles.
   *
   * @param array $roles
   *   The role IDs.
   * @param array $permissions
   *   Extra permissions to grant.
   *
   * @return \Drupal\user\UserInterface
   *   The user.
   */
  protected function createEditorialUser(array $roles, array $permissions = []): UserInterface {
    $user = $this->drupalCreateUser($permissions);
    foreach ($roles as $role) {
      $user->addRole($role);
    }
    $user->save();

    return $user;
  }

  /**
   * Asserts the current workflow state shown in the moderation form.
   *
   * @param string $state
   *   The expected state label.
   */
  protected function assertCurrentWorkflowState(string $state): void {
    $this->assertSession()->elementTextEquals('css', '.content-moderation-entity-moderation-form .form-item-current', 'Moderation state ' . $state);
  }

  /**
   * Asserts that a select has exactly the given options, in the given order.
   *
   * @param string $select
   *   The select locator.
   * @param array $expected_options
   *   The expected option labels.
   */
  protected function assertSelectOptions(string $select, array $expected_options): void {
    $field = $this->assertSession()->selectExists($select);
    $options = [];
    foreach ($field->findAll('css', 'option') as $option) {
      $options[] = $option->getText();
    }
    $this->assertEquals($expected_options, $options);
  }

}
