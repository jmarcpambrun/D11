<?php

declare(strict_types=1);

namespace Drupal\maestro\Plugin\views\field;

use Drupal\Core\Form\FormStateInterface;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Whether the person viewing can run a task, as Maestro decides it.
 *
 * Shows one text for tasks the current user can run, by name or through a
 * role, and another for the rest. Hidden and used as a replacement token, it
 * can set a row class, such as one that highlights the viewer's own tasks in
 * a list of everyone's.
 *
 * @ingroup views_field_handlers
 */
#[ViewsField('maestro_assigned_to_current_user')]
class MaestroAssignedToCurrentUser extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    // Decided per row from the task's assignments.
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['assigned_text'] = ['default' => 'Yes'];
    $options['not_assigned_text'] = ['default' => 'No'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    $form['assigned_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text when the current user can run the task'),
      '#default_value' => $this->options['assigned_text'],
    ];
    $form['not_assigned_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text otherwise'),
      '#default_value' => $this->options['not_assigned_text'],
    ];
    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $item = $values->_entity ?? NULL;
    $queue_id = match ($item?->getEntityTypeId()) {
      'maestro_queue' => $item->id(),
      'maestro_production_assignments' => $item->queue_id->getString(),
      default => NULL,
    };
    if (!$queue_id) {
      return '';
    }
    $assigned = MaestroEngine::canUserExecuteTask($queue_id, \Drupal::currentUser()->id());
    return [
      '#plain_text' => (string) $this->options[$assigned ? 'assigned_text' : 'not_assigned_text'],
      '#cache' => ['contexts' => ['user']],
    ];
  }

}
