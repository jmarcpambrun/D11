<?php

declare(strict_types=1);

namespace Drupal\maestro\Plugin\views\field;

use Drupal\maestro\Engine\MaestroEngine;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The label of the workflow status stage a task belongs to.
 *
 * The template's label for the task's stage, the same one the "Stage label
 * from the template" field on process status gives, so a task can be shown
 * or compared with its stage. Empty for tasks that take part in no stage.
 *
 * @ingroup views_field_handlers
 */
#[ViewsField('maestro_queue_stage_label')]
class MaestroQueueStageLabel extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->ensureMyTable();
    $this->addAdditionalFields(['task_id', 'process_id']);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $process_id = $this->getValue($values, 'process_id');
    $task_id = $this->getValue($values, 'task_id');
    if (!$process_id || !$task_id) {
      return '';
    }
    $template_id = self::templateId((int) $process_id);
    if ($template_id === NULL) {
      return '';
    }
    $template = MaestroEngine::getTemplate($template_id);
    $task = $template?->tasks[$task_id] ?? NULL;
    if (empty($task['participate_in_workflow_status_stage']) || !isset($task['workflow_status_stage_number'])) {
      return '';
    }
    return $this->sanitizeValue(self::stageMessages($template_id)[$task['workflow_status_stage_number']] ?? '');
  }

  /**
   * Gets a process's template, once per request.
   */
  protected static function templateId(int $process_id): ?string {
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
