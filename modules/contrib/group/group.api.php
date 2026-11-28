<?php

/**
 * @file
 * Hooks specific to the Group module.
 */

use Drupal\Core\Form\FormStateInterface;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRelationshipInterface;

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter the links for the group_operations block.
 *
 * @param array $operations
 *   A list of links to be set in an 'operations' element.
 * @param \Drupal\group\Entity\GroupInterface $group
 *   The group to alter the operations for.
 *
 * @see \Drupal\group\Plugin\Block\GroupOperationsBlock
 * @see \Drupal\Core\Render\Element\Dropbutton
 */
function hook_group_operations_alter(array &$operations, GroupInterface $group) {
  if ($group->label() == 'Hotel California') {
    unset($operations['group-leave']);
  }
}

/**
 * Alter the relationship fields on a combined create form.
 *
 * When a group is created along with the creator's membership, or an entity is
 * created directly inside a group, the relationship's form display is added to
 * the group or entity form as a fieldset. The regular form alter hooks for the
 * relationship form are not invoked for this fieldset, as they were written
 * for a standalone form. Use this hook instead. If you want the same changes
 * on both forms, call a shared function from both hooks.
 *
 * Keep in mind that the fieldset is part of another form:
 * - $form_state belongs to the group or entity form, not the relationship
 *   form. Its form object will therefore return that form's entity.
 * - The fieldset uses #tree, so values of elements you add are found under
 *   the fieldset's #parents in $form_state.
 * - Use #element_validate to validate the elements you add.
 * - Use #entity_builders to copy values onto the relationship. These are
 *   invoked when validating the form, after the group and target entity have
 *   been set on the relationship. Like any other callback in the group or
 *   entity form, a builder of the form '::methodName' is called on the form
 *   object of that form, not on a relationship form. Use a function name, a
 *   static method or another callable instead.
 * - Do not add buttons or submit handlers. The relationship is saved after the
 *   group or entity was, so use the regular entity hooks to act on that, e.g.:
 *   hook_group_relationship_insert().
 * - You can make the fieldset visible by adding visible elements, even if the
 *   relationship type has no fields of its own to show.
 *
 * @param array $element
 *   The fieldset containing the relationship fields.
 * @param \Drupal\Core\Form\FormStateInterface $form_state
 *   The form state of the group or entity form.
 * @param array $context
 *   An associative array containing:
 *   - group_relationship: The relationship the fields were built for. This is
 *     not the relationship that will be saved, a new one is created and built
 *     from the submitted values when the form is validated.
 *   - group: The group the relationship will be created in. When creating a
 *     group, this is the group that is being created.
 *   - plugin_id: The ID of the group relation plugin of the relationship.
 *   - form_entity: The entity of the form the fieldset was added to. This is
 *     either the group or the entity that is being created.
 *
 * @see \Drupal\group\Form\CreateFormEnhancer
 */
function hook_group_relationship_create_form_alter(array &$element, FormStateInterface $form_state, array $context) {
  if ($context['plugin_id'] !== 'group_membership') {
    return;
  }

  $element['newsletter'] = [
    '#type' => 'checkbox',
    '#title' => t('Subscribe to the group newsletter'),
  ];
  $element['#entity_builders'][] = 'mymodule_group_relationship_newsletter_builder';
}

/**
 * Example entity builder for hook_group_relationship_create_form_alter().
 */
function mymodule_group_relationship_newsletter_builder(string $entity_type_id, GroupRelationshipInterface $group_relationship, array $element, FormStateInterface $form_state) {
  $parents = array_merge($element['#parents'], ['newsletter']);
  $group_relationship->set('field_newsletter', (bool) $form_state->getValue($parents));
}

/**
 * @} End of "addtogroup hooks".
 */
