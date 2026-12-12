<?php

namespace Drupal\maestro\Plugin\views\field;

use Drupal\Core\Form\FormStateInterface;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro\Utility\TaskHandler;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Drupal\Core\Url;
use Drupal\Component\Utility\UrlHelper;


/**
 * Field handler to create a usable link to the task via the handler field.
 *
 * @ingroup views_field_handlers
 *
 * @ViewsField("maestro_active_handler")
 */
class MaestroEngineActiveHandler extends FieldPluginBase {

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

    $options['show_as_link'] = ['default' => '0'];
    $options['link_text'] = ['default' => $this->t('Link')];
    $options['only_assignees'] = ['default' => FALSE];

    return $options;
  }

  /**
   * Provide the options form.
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {

    $form['show_as_link'] = [
      '#title' => $this->t('Show as an HTML link'),
      '#type' => 'checkbox',
      '#default_value' => isset($this->options['show_as_link']) ? $this->options['show_as_link'] : 0,
    ];

    $form['link_text'] = [
      '#title' => $this->t('Text used for the link'),
      '#type' => 'textfield',
      '#default_value' => isset($this->options['link_text']) ? $this->options['link_text'] : $this->t('Link'),
      '#states' => [
        'visible' => [
          ':input[name="options[show_as_link]"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['only_assignees'] = [
      '#title' => $this->t('Only show to people who can run the task'),
      '#description' => $this->t("Leaves the field empty for everyone else, such as on a view that lists other people's tasks."),
      '#type' => 'checkbox',
      '#default_value' => !empty($this->options['only_assignees']),
    ];

    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    global $base_url;

    $item = $values->_entity;
    // This will ONLY work for production assignments and/or maestro queues.
    if ($item->getEntityTypeId() == 'maestro_production_assignments' || $item->getEntityTypeId() == 'maestro_queue') {
      // We are of the right types.  So let's get the right queue ID.
      if ($item->getEntityTypeId() == 'maestro_production_assignments') {
        $queueID = $item->queue_id->getString();
      }
      else {
        $queueID = $item->id->getString();
      }

      if (!empty($this->options['only_assignees']) && !MaestroEngine::canUserExecuteTask($queueID, \Drupal::currentUser()->id())) {
        return ['#cache' => ['contexts' => ['user']]];
      }

      $taskhandler = TaskHandler::getHandlerURL($queueID);
      // Batch and conditional tasks have no interactive destination.
      if (!$taskhandler) {
        return ['#plain_text' => '—'];
      }

      if (isset($this->options['show_as_link']) && $this->options['show_as_link'] == 1) {
        $uri = UrlHelper::isExternal($taskhandler) ? $taskhandler : 'internal:' . $taskhandler;
        $build['handler'][$queueID]['execute'] = [
          '#type' => 'link',
          '#title' => isset($this->options['link_text']) ? $this->options['link_text'] : $this->t('Link'),
          '#url' => Url::fromUri($uri),
          '#attributes' => ['title' => $taskhandler],
        ];
      }
      else {
        $build['handler'][$queueID]['execute'] = [
          '#plain_text' => $taskhandler,
        ];
      }

      if (!empty($this->options['only_assignees'])) {
        $build['#cache']['contexts'][] = 'user';
      }
      return $build;
    }
    else {
      return '';
    }
  }

}
