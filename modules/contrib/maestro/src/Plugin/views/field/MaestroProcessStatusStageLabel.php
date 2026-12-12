<?php

declare(strict_types=1);

namespace Drupal\maestro\Plugin\views\field;

use Drupal\Core\Form\FormStateInterface;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The label of a process status stage, as its template defines it.
 *
 * A process's own stage message follows the path the process took, so
 * processes in the same stage can carry different messages. This field gives
 * the template's label for the stage instead, the one a new process starts
 * with, so rows can be listed or grouped by stage under one name.
 *
 * The template is the row's process's template. A view that groups rows from
 * many processes by stage number, and so can't add the process to the query,
 * can take the template from one of its contextual filters instead.
 *
 * @ingroup views_field_handlers
 */
#[ViewsField('maestro_process_status_stage_label')]
class MaestroProcessStatusStageLabel extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['template_argument'] = ['default' => ''];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    $arguments = [];
    foreach ($this->view->display_handler->getHandlers('argument') as $id => $argument) {
      $arguments[$id] = $argument->adminLabel();
    }
    $form['template_argument'] = [
      '#type' => 'select',
      '#title' => $this->t('Template'),
      '#options' => ['' => $this->t("The row's process's template")] + $arguments,
      '#default_value' => $this->options['template_argument'],
      '#description' => $this->t("Or the template named by a contextual filter, for a view that groups stages from many processes and so can't include each row's process."),
    ];
    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->ensureMyTable();
    $fields = ['stage_number'];
    if ($this->options['template_argument'] === '') {
      $fields[] = 'process_id';
    }
    $this->addAdditionalFields($fields);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $template_id = $this->getTemplateId($values);
    if ($template_id === NULL) {
      return '';
    }
    $stage = $this->getValue($values, 'stage_number');
    return $this->sanitizeValue(self::stageMessages($template_id)[$stage] ?? '');
  }

  /**
   * Gets the machine name of the template the row's stage belongs to.
   */
  protected function getTemplateId(ResultRow $values): ?string {
    $argument_id = $this->options['template_argument'];
    if ($argument_id !== '') {
      $argument = $this->view->argument[$argument_id] ?? NULL;
      $value = $argument?->getValue();
      return $value === NULL || $value === '' ? NULL : (string) $value;
    }
    $process_id = $this->getValue($values, 'process_id');
    if (!$process_id) {
      return NULL;
    }
    $templates = &drupal_static(__METHOD__, []);
    if (!array_key_exists($process_id, $templates)) {
      $templates[$process_id] = MaestroEngine::getTemplateIdFromProcessId($process_id) ?: NULL;
    }
    return $templates[$process_id];
  }

  /**
   * Gets a template's stage messages, once per request.
   */
  protected static function stageMessages(string $template_id): array {
    $messages = &drupal_static(__METHOD__, []);
    return $messages[$template_id] ??= MaestroEngine::getTemplateStageMessages($template_id);
  }

}
