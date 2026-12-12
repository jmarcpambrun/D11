<?php

namespace Drupal\computed_field_ui\Hook;

use Drupal\computed_field_ui\Entity\Handler\ComputedFieldListBuilder;
use Drupal\computed_field_ui\Form\ComputedFieldDeleteForm;
use Drupal\computed_field_ui\Form\ComputedFieldForm;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for computed_field_ui.
 */
class ComputedFieldUiHooks {

  /**
   * Implements hook_entity_type_build().
   */
  #[Hook('entity_type_build')]
  public function entityTypeBuild(array &$entity_types) {
    $entity_types['computed_field']->setFormClass('default', ComputedFieldForm::class);
    $entity_types['computed_field']->setFormClass('edit', ComputedFieldForm::class);
    $entity_types['computed_field']->setFormClass('delete', ComputedFieldDeleteForm::class);
    $entity_types['computed_field']->setListBuilderClass(ComputedFieldListBuilder::class);
    $entity_types['computed_field']->setLinkTemplate('collection', '/admin/reports/fields/computed');
  }

}
