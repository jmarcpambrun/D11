<?php

namespace Drupal\maestro\Plugin\views\field;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The label of, or a link to, the entity an entity identifiers entry points to.
 *
 * Shows the entity's label as plain text, the label as a link to the entity,
 * or a link with fixed text such as "View". A link can open the entity in a
 * modal dialog. Links are only given to people who can view the entity.
 *
 * @ingroup views_field_handlers
 */
#[ViewsField('maestro_entity_identifiers_label')]
class MaestroEngineEntityIdentifierEntityLabel extends FieldPluginBase {

  /**
   * The label as plain text.
   */
  const DISPLAY_TITLE = 'title';

  /**
   * The label as a link to the entity.
   */
  const DISPLAY_TITLE_LINK = 'title_link';

  /**
   * A link to the entity with the configured link text.
   */
  const DISPLAY_LINK = 'link';

  /**
   * {@inheritdoc}
   */
  public function query() {
    // No Query to be done.
  }

  /**
   * Define the available options.
   *
   * @return array
   *   The array of options.
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    // Views saved before the display option only have this checkbox. It is
    // still read when the display option is empty.
    $options['link_to_entity'] = ['default' => 0];
    $options['display'] = ['default' => ''];
    $options['link_text'] = ['default' => 'View'];
    $options['modal'] = ['default' => FALSE];
    $options['modal_width'] = ['default' => '80%'];
    return $options;
  }

  /**
   * Provide the options form.
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    $form['display'] = [
      '#type' => 'radios',
      '#title' => $this->t('Show'),
      '#options' => [
        static::DISPLAY_TITLE => $this->t('Title only'),
        static::DISPLAY_TITLE_LINK => $this->t('Title as a link to the entity'),
        static::DISPLAY_LINK => $this->t('Link only, with the text below'),
      ],
      '#default_value' => $this->getDisplay(),
      '#description' => $this->t('Links are only shown to people who can view the entity. Others see the title as plain text, or nothing for "Link only".'),
    ];
    $form['link_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link text'),
      '#default_value' => $this->options['link_text'],
      '#states' => [
        'visible' => [':input[name="options[display]"]' => ['value' => static::DISPLAY_LINK]],
      ],
    ];
    $form['modal'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Open the link in a modal dialog'),
      '#default_value' => $this->options['modal'],
      '#states' => [
        'invisible' => [':input[name="options[display]"]' => ['value' => static::DISPLAY_TITLE]],
      ],
    ];
    $form['modal_width'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Dialog width'),
      '#description' => $this->t('A CSS width, such as 80% or 900px.'),
      '#default_value' => $this->options['modal_width'],
      '#size' => 10,
      '#states' => [
        'visible' => [
          ':input[name="options[modal]"]' => ['checked' => TRUE],
          ':input[name="options[display]"]' => ['!value' => static::DISPLAY_TITLE],
        ],
      ],
    ];

    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitOptionsForm(&$form, FormStateInterface $form_state) {
    parent::submitOptionsForm($form, $form_state);
    // Keep the old checkbox in step, for anything that still reads it.
    $options = $form_state->getValue('options');
    $form_state->setValue(['options', 'link_to_entity'], ($options['display'] ?? '') === static::DISPLAY_TITLE ? 0 : 1);
  }

  /**
   * Gets what the field shows, reading the old checkbox for older views.
   *
   * @return string
   *   One of the DISPLAY_* constants.
   */
  protected function getDisplay(): string {
    $display = $this->options['display'] ?? '';
    if (in_array($display, [static::DISPLAY_TITLE, static::DISPLAY_TITLE_LINK, static::DISPLAY_LINK], TRUE)) {
      return $display;
    }
    return empty($this->options['link_to_entity']) ? static::DISPLAY_TITLE : static::DISPLAY_TITLE_LINK;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    // The identifiers entry, through the field's relationship if it has one.
    $item = $this->getEntity($values);
    // This will ONLY work for maestro entity identifiers.
    if (!$item || $item->getEntityTypeId() != 'maestro_entity_identifiers') {
      return '';
      }
    $entity_type_manager = \Drupal::entityTypeManager();
    $entity_type = $item->entity_type->getString();
    if (!$entity_type_manager->hasDefinition($entity_type)) {
      return '';
    }
    $entity = $entity_type_manager->getStorage($entity_type)->load($item->entity_id->getString());
    if (!$entity) {
      return '';
    }

    $display = $this->getDisplay();
    $cacheability = CacheableMetadata::createFromObject($entity);
    $label = (string) $entity->label();

    $build = ['#plain_text' => $label];
    if ($display !== static::DISPLAY_TITLE) {
      $access = $entity->access('view', NULL, TRUE);
      $cacheability->addCacheableDependency($access);
      if ($access->isAllowed() && $entity->hasLinkTemplate('canonical')) {
        $build = [
          '#type' => 'link',
          '#title' => $display === static::DISPLAY_LINK ? (string) $this->options['link_text'] : $label,
          '#url' => $entity->toUrl('canonical', ['query' => ['maestro' => 1]]),
          '#attributes' => ['class' => ['maestro_who_completed_field']],
        ];
        if (!empty($this->options['modal'])) {
          $build['#attributes']['class'][] = 'use-ajax';
          $build['#attributes']['data-dialog-type'] = 'modal';
          $build['#attributes']['data-dialog-options'] = Json::encode([
            'width' => $this->options['modal_width'] ?: '80%',
            'title' => $label,
          ]);
          $build['#attached']['library'][] = 'core/drupal.dialog.ajax';
        }
      }
      elseif ($display === static::DISPLAY_LINK) {
        // Nothing to link to, and no title to fall back on.
        $build = [];
    }
    }
    $cacheability->applyTo($build);
    return $build;
  }

}
