<?php

namespace Drupal\computed_field\Hook;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Field info hook implementations for computed_field.
 */
class FieldInfoHooks {

  /**
   * Implements hook_entity_base_field_info_alter().
   */
  #[Hook('entity_base_field_info_alter')]
  public function entityBaseFieldInfoAlter(&$fields, EntityTypeInterface $entity_type) {
    // Define base fields from automatic computed field plugins. We do this in
    // the alter hook rather than the base hook so that computed field plugins
    // can determine their attaching scope based on existing fields. This allows
    // a computed field whose output is based on the values of stored fields to
    // automatically show in the same places as the dependent fields.
    $computed_field_plugin_manager = \Drupal::service('plugin.manager.computed_field');
    $automatic_computed_field_plugins = $computed_field_plugin_manager->getAutomaticPlugins($entity_type);
    foreach ($automatic_computed_field_plugins as $plugin_id => $plugin) {
      $plugin->attachAsBaseField($fields, $entity_type);
    }
  }

  /**
   * Implements hook_entity_bundle_field_info().
   */
  #[Hook('entity_bundle_field_info')]
  public function entityBundleFieldInfo(EntityTypeInterface $entity_type, $bundle, array $base_field_definitions) {
    // Define bundle fields from computed field config entities.
    $fields = [];
    $computed_fields = \Drupal::service('entity_type.manager')->getStorage('computed_field')->loadMultiple();
    foreach ($computed_fields as $computed_field) {
      if ($computed_field->getTargetEntityTypeId() != $entity_type->id()) {
        continue;
      }
      if ($computed_field->getTargetBundle() != $bundle) {
        continue;
      }
      $fields[$computed_field->getName()] = $computed_field;
    }
    return $fields;
  }

  /**
   * Implements hook_entity_bundle_field_info_alter().
   */
  #[Hook('entity_bundle_field_info_alter')]
  public function entityBundleFieldInfoAlter(&$fields, EntityTypeInterface $entity_type, $bundle) {
    // Define bundle fields from automatic computed field plugins. We do this in
    // the alter hook rather than the base hook so that computed field plugins
    // can determine their attaching scope based on existing fields. This allows
    // a computed field whose output is based on the values of stored fields to
    // automatically show in the same places as the dependent fields.
    $computed_field_plugin_manager = \Drupal::service('plugin.manager.computed_field');
    $automatic_computed_field_plugins = $computed_field_plugin_manager->getAutomaticPlugins($entity_type);
    foreach ($automatic_computed_field_plugins as $plugin_id => $plugin) {
      $plugin->attachAsBundleField($fields, $entity_type, $bundle);
    }
  }

}
