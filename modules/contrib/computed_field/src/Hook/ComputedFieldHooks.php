<?php

namespace Drupal\computed_field\Hook;

use Drupal\computed_field\Field\ComputedFieldDefinitionWithValuePluginInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for computed_field.
 */
class ComputedFieldHooks {

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.computed_field':
        return t("The Computed Field module allows creation of fields on entities which supply dynamically-computed values.");
    }
  }

  /**
   * Implements hook_entity_view_alter().
   */
  #[Hook('entity_view_alter')]
  public function entityViewAlter(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display) {
    // This replaces the build array for a computed field with a lazy builder, if
    // the computed field's plugin requests this. The lazy builder then returns
    // the build array for just the computed field. This relies on the
    // (undocumented!!) fact that viewing a single entity field doesn't invoke
    // this hook, because otherwise this would be circular.
    if (!$entity instanceof FieldableEntityInterface) {
      return;
    }
    // Don't act if the entity does not have an ID, because the lazy builder will
    // be unable to load it from storage. This happens for instance during a
    // preview.
    if (!$entity->id()) {
      return;
    }
    $field_definitions = $entity->getFieldDefinitions();
    foreach ($field_definitions as $field_definition) {
      // Only act on our computed fields.
      if (!$field_definition instanceof ComputedFieldDefinitionWithValuePluginInterface) {
        continue;
      }
      /** @var \Drupal\computed_field\Field\ComputedFieldDefinitionWithValuePluginInterface \Drupal\Core\Field\FieldDefinitionInterface $field_definition */
      $field_name = $field_definition->getName();
      // Only act on fields present in the render array.
      if (!isset($build[$field_name])) {
        continue;
      }
      // Only act if the computed field plugin requests use of a lazy builder. If
      // it doesn't, that means its value can be cached with the host entity.
      $field_value_plugin = $field_definition->getFieldValuePlugin();
      if (!$field_value_plugin->useLazyBuilder($entity, $field_definition)) {
        continue;
      }
      /** @var \Drupal\Core\Entity\FieldableEntityInterface $entity */
      $entity = $build['#' . $entity->getEntityTypeId()];
      // Replace the field build array with our lazy builder.
      $build[$field_name] = [
        '#lazy_builder' => [
          'computed_field.computed_field_builder:viewField',
                [
                  $entity->getEntityTypeId(),
                  $entity->id(),
                  $field_name,
                  $display->getMode(),
                ],
        ],
        '#create_placeholder' => TRUE,
        '#weight' => $build[$field_name]['#weight'],
      ];
    }
  }

  /**
   * Implements hook_entity_operation_alter().
   */
  #[Hook('entity_operation_alter')]
  public function entityOperationAlter(array &$operations, EntityInterface $entity) {
    // Remove the storage settings operation from computed fields shown on 'Manage
    // fields' lists. This gets added by \Drupal\field_ui\FieldConfigListBuilder
    // when we sneak our computed field entities into its lists.
    if ($entity->getEntityTypeId() == 'computed_field') {
      unset($operations['storage-settings']);
    }
  }

}
