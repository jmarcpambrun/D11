<?php

declare(strict_types=1);

namespace Drupal\group\Form;

use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRelationshipInterface;
use Drupal\group\Entity\Storage\GroupRelationshipStorageInterface;
use Drupal\group\Entity\Storage\GroupRelationshipTypeStorageInterface;

/**
 * Enhances entity and group forms to allow inline group relationship creation.
 *
 * @ingroup group
 */
class CreateFormEnhancer implements CreateFormEnhancerInterface {

  // We add callbacks to this service to the forms we enhance, so it needs to
  // be serializable for when those forms are cached, e.g.: On AJAX requests.
  use DependencySerializationTrait;
  use StringTranslationTrait;

  /**
   * The name of the fieldset to inject into the original form.
   *
   * @var string
   */
  protected const string FIELDSET_NAME = 'group_relationship';

  /**
   * The form state key to store the group relationship.
   *
   * @var string
   */
  protected const string GROUP_RELATIONSHIP_KEY = 'cfe_group_relationship';

  /**
   * The form state key to store the group relationship values for creation.
   *
   * @var string
   */
  protected const string GROUP_RELATIONSHIP_VALUES_KEY = 'cfe_group_relationship_values';

  /**
   * The form state key to store the group relationship form display.
   *
   * @var string
   */
  protected const string FORM_DISPLAY_KEY = 'cfe_form_display';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountProxyInterface $currentUser,
    protected ModuleHandlerInterface $moduleHandler,
    protected ThemeManagerInterface $themeManager,
    TranslationInterface $string_translation,
  ) {
    $this->stringTranslation = $string_translation;
  }

  /**
   * {@inheritdoc}
   */
  public function enhanceGroupFormSubmit(array &$submit): void {
    $submit['#submit'][] = [$this, 'submitGroupForm'];
  }

  /**
   * {@inheritdoc}
   */
  public function enhanceGroupForm(array &$form, FormStateInterface $form_state, array $relationship_values = []): void {
    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $group = $form_object->getEntity();
    assert($group instanceof GroupInterface);

    $this->enhanceForm(
      $form,
      $form_state,
      $group,
      'group_membership',
      'validateGroupForm',
      $this->t('Membership information'),
      $relationship_values,
    );
  }

  /**
   * Validates the group form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function validateGroupForm(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $this->validateForm(
      $form,
      $form_state,
      $form_object->getEntity(),
      (int) $this->currentUser->id(),
      'Failed to validate membership: @message',
    );
  }

  /**
   * Submits the group form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function submitGroupForm(array &$form, FormStateInterface $form_state): void {
    $this->submitForm($form, $form_state, 'gid');
  }

  /**
   * {@inheritdoc}
   */
  public function enhanceEntityFormSubmit(array &$submit): void {
    $submit['#submit'][] = [$this, 'submitEntityForm'];
  }

  /**
   * {@inheritdoc}
   */
  public function enhanceEntityForm(array &$form, FormStateInterface $form_state, GroupInterface $group, string $plugin_id, array $relationship_values = []): void {
    $this->enhanceForm(
      $form,
      $form_state,
      $group,
      $plugin_id,
      'validateEntityForm',
      $this->t('Relationship information'),
      $relationship_values,
    );
  }

  /**
   * Validates the entity form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function validateEntityForm(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $this->validateForm(
      $form,
      $form_state,
      $form_state->get('group'),
      $form_object->getEntity(),
      'Failed to validate relationship: @message',
    );
  }

  /**
   * Submits the entity form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function submitEntityForm(array &$form, FormStateInterface $form_state): void {
    $this->submitForm($form, $form_state, 'entity_id');
  }

  /**
   * Enhances the form.
   *
   * @param array $form
   *   The form to enhance.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\group\Entity\GroupInterface $group
   *   The group the relationship will belong to.
   * @param string $plugin_id
   *   The plugin the relationship will use.
   * @param string $validate_method
   *   Name of the method on this class used for validation.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $fieldset_title
   *   Title for the fieldset containing the relationship fields.
   * @param array $relationship_values
   *   (optional) Additional values to instantiate the relationship with.
   */
  protected function enhanceForm(array &$form, FormStateInterface $form_state, GroupInterface $group, string $plugin_id, string $validate_method, TranslatableMarkup $fieldset_title, array $relationship_values = []): void {
    $form['#validate'][] = [$this, $validate_method];

    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $group_relationship_type_id = $this->getGroupRelationshipTypeStorage()->getRelationshipTypeId($group->bundle(), $plugin_id);
    $group_relationship_values = ['type' => $group_relationship_type_id] + $relationship_values;
    $form_state->set(self::GROUP_RELATIONSHIP_VALUES_KEY, $group_relationship_values);

    // Provide a fieldset where we will put the group relationship form display.
    $element = [
      '#type' => 'fieldset',
      '#title' => $fieldset_title,
      '#weight' => 1986,
      // This is important so the individual fields map their value to entries
      // in an array. If we do not specify this and both the original form and
      // the relationship form have a field with the same name, we get into
      // trouble.
      '#parents' => [self::FIELDSET_NAME],
      '#tree' => TRUE,
    ];

    // Attach the form display of the group relationship to the fieldset. We
    // use the form state of the form we are enhancing, so that the widgets
    // keep track of their state (item count, etc.) where Form API expects it.
    // This does not clash with the original form's widgets, as they key their
    // state by their #parents.
    $group_relationship = $this->getGroupRelationshipStorage()->create($group_relationship_values);
    $form_display = EntityFormDisplay::collectRenderDisplay($group_relationship, 'add');
    $form_display->buildForm($group_relationship, $element, $form_state);
    $form_state->set(self::FORM_DISPLAY_KEY, $form_display);

    // Hide fields we will provide the value for.
    $element['entity_id']['#access'] = FALSE;
    $element['langcode']['#access'] = FALSE;

    // Allow other modules and themes to alter the relationship form. We do not
    // invoke the regular form alter hooks for the relationship form as those
    // were written for a standalone form, not a fieldset inside another form.
    $context = [
      'group_relationship' => $group_relationship,
      'group' => $group,
      'plugin_id' => $plugin_id,
      'form_entity' => $form_object->getEntity(),
    ];
    $this->moduleHandler->alter('group_relationship_create_form', $element, $form_state, $context);
    $this->themeManager->alter('group_relationship_create_form', $element, $form_state, $context);

    // If nothing is left to show, hide the fieldset altogether.
    $element['#access'] = !empty(Element::getVisibleChildren($element));

    $form[self::FIELDSET_NAME] = $element;
  }

  /**
   * Validates the form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param \Drupal\group\Entity\GroupInterface|int $group
   *   The group (ID) to set on the relationship.
   * @param \Drupal\Core\Entity\EntityInterface|int $entity
   *   The target entity (ID) to set on the relationship.
   * @param string $error_message
   *   The error message to display when something didn't validate that is not
   *   shown on the form. Use the "@message" placeholder for the violation
   *   message.
   */
  protected function validateForm(array &$form, FormStateInterface $form_state, GroupInterface|int $group, EntityInterface|int $entity, string $error_message): void {
    $element = &$form[self::FIELDSET_NAME];

    $form_display = $form_state->get(self::FORM_DISPLAY_KEY);
    assert($form_display instanceof EntityFormDisplay);

    $group_relationship = $this->getGroupRelationshipStorage()->create($form_state->get(self::GROUP_RELATIONSHIP_VALUES_KEY));
    $form_display->extractFormValues($group_relationship, $element, $form_state);

    // We only set these after the display had its say, or they would get
    // overwritten by the hidden widgets. This way, builders can use them.
    $this->setProvidedValues($group_relationship, $group, $entity);

    // Invoke all specified builders for copying form values to the entity, as
    // an entity form would. This is how alter hooks get their values onto the
    // relationship. Note that '::methodName' builders resolve against the form
    // object of the form we enhanced, as documented for the alter hook.
    foreach ($element['#entity_builders'] ?? [] as $builder) {
      $callable = $form_state->prepareCallback($builder);
      $callable($group_relationship->getEntityTypeId(), $group_relationship, $element, $form_state);
    }

    // Make sure builders did not change the values we provide.
    $this->setProvidedValues($group_relationship, $group, $entity);
    $form_state->set(self::GROUP_RELATIONSHIP_KEY, $group_relationship);

    $violations = $group_relationship->validate();

    // Like an entity form, ignore violations for fields that are not on the
    // form, such as the group. The exception is the target entity, which we
    // hide but is where the cardinality constraint reports its violations.
    $field_names = array_keys($group_relationship->getFieldDefinitions());
    $edited_field_names = array_merge(array_keys($form_display->getComponents()), ['entity_id']);
    $violations->filterByFields(array_diff($field_names, $edited_field_names));

    // Violations for the target entity or that are not about any field in
    // particular would not show up on the form, so we flag them on the
    // fieldset. We do this before filtering by field access, as these are not
    // about the user's input.
    foreach ([$violations->getByField('entity_id'), $violations->getEntityViolations()] as $list) {
      foreach ($list as $violation) {
        $form_state->setError($element, $this->t($error_message, ['@message' => $violation->getMessage()]));
      }
    }

    // Let the widgets flag the remaining violations on the fields the user can
    // edit, like an entity form would.
    $violations->filterByFields(['entity_id']);
    $violations->filterByFieldAccess($this->currentUser);
    $form_display->flagWidgetsErrorsFromViolations($violations, $element, $form_state);
  }

  /**
   * Submits the form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param string $base_field
   *   The base field on the relationship to store the newly created entity.
   */
  protected function submitForm(array &$form, FormStateInterface $form_state, string $base_field): void {
    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    // Entity forms such as NodeForm catch a failed save instead of rethrowing
    // the exception, so the remaining submit handlers still run. We need to
    // check if an entity actually still exists before we can add a relationship
    // for it.
    $entity = $form_object->getEntity();
    if (!$this->entityExists($entity)) {
      return;
    }

    $group_relationship = $form_state->get(self::GROUP_RELATIONSHIP_KEY);
    $group_relationship->set($base_field, $entity->id());
    $this->getGroupRelationshipStorage()->save($group_relationship);
  }

  /**
   * Checks whether an entity was actually saved to its storage.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to check.
   *
   * @return bool
   *   Whether the entity exists in its storage.
   */
  protected function entityExists(EntityInterface $entity): bool {
    if ($entity->isNew()) {
      return FALSE;
    }

    // Use a query so we do not get a stale result from the entity caches.
    $entity_type = $entity->getEntityType();
    return (bool) $this->entityTypeManager
      ->getStorage($entity_type->id())
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition($entity_type->getKey('id'), $entity->id())
      ->count()
      ->execute();
  }

  /**
   * Sets the values we provide on the relationship.
   *
   * @param \Drupal\group\Entity\GroupRelationshipInterface $group_relationship
   *   The group relationship to set the values on.
   * @param \Drupal\group\Entity\GroupInterface|int $group
   *   The group (ID) to set on the relationship.
   * @param \Drupal\Core\Entity\EntityInterface|int $entity
   *   The target entity (ID) to set on the relationship.
   */
  protected function setProvidedValues(GroupRelationshipInterface $group_relationship, GroupInterface|int $group, EntityInterface|int $entity): void {
    $group_relationship->set('gid', $group);
    $group_relationship->set('entity_id', $entity);
  }

  /**
   * Gets the group relationship storage.
   *
   * @return \Drupal\group\Entity\Storage\GroupRelationshipStorageInterface
   *   The group relationship storage.
   */
  protected function getGroupRelationshipStorage(): GroupRelationshipStorageInterface {
    return $this->entityTypeManager->getStorage('group_relationship');
  }

  /**
   * Gets the group relationship type storage.
   *
   * @return \Drupal\group\Entity\Storage\GroupRelationshipTypeStorageInterface
   *   The group relationship type storage.
   */
  protected function getGroupRelationshipTypeStorage(): GroupRelationshipTypeStorageInterface {
    return $this->entityTypeManager->getStorage('group_relationship_type');
  }

}
