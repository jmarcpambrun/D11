<?php

namespace Drupal\maestro_tool_task\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for maestro_tool_task.
 */
class MaestroToolTaskHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'plugin.manager.tool')]
    protected ToolManager $toolManager,
  ) {}

  /**
   * Implements hook_maestro_template_validation_check().
   *
   * Reports Tool tasks that pass an AI task's answer into a tool that changes
   * data or starts something. Workflow data can steer an AI task's answer
   * (prompt injection), and the Tool task then runs the tool with that answer
   * without anyone reviewing it. This is information only: whether that's
   * acceptable is the template builder's decision.
   */
  #[Hook('maestro_template_validation_check')]
  public function maestroTemplateValidationCheck($templateMachineName, &$validation_failure_tasks, &$validation_information_tasks): void {
    $template = MaestroEngine::getTemplate($templateMachineName);
    if (!$template) {
      return;
    }

    // Where each AI task in the template stores its answer.
    $ai_variables = [];
    $ai_storage = [];
    foreach ($template->tasks as $task) {
      if (($task['tasktype'] ?? '') !== 'MaestroAITask') {
        continue;
      }
      $ai = $task['data']['ai'] ?? [];
      $return_into = $ai['ai_return_into'] ?? '';
      if ($return_into === 'process_variable' && !empty($ai['ai_return_into_process_variable'])) {
        $ai_variables[$ai['ai_return_into_process_variable']][] = $task['label'];
      }
      elseif ($return_into === 'ai_task_entity' && !empty($ai['ai_return_into_ai_variable'])) {
        $ai_storage[$ai['ai_return_into_ai_variable']][] = $task['label'];
      }
    }
    if (!$ai_variables && !$ai_storage) {
      return;
    }

    foreach ($template->tasks as $task) {
      if (($task['tasktype'] ?? '') !== 'MaestroToolTask') {
        continue;
      }
      $tool_id = $task['data']['tool']['tool_id'] ?? '';
      if (!$tool_id || !$this->toolManager->hasDefinition($tool_id)) {
        continue;
      }
      /** @var \Drupal\tool\Tool\ToolDefinition $definition */
      $definition = $this->toolManager->getDefinition($tool_id);
      if (!$definition->isDestructive()) {
        continue;
      }

      foreach (($task['data']['tool']['inputs'] ?? []) as $input_name => $value) {
        $sources = [];
        preg_match_all('/\[maestro:process-variable-value:([a-zA-Z0-9_]+)\]/', (string) $value, $matches);
        foreach (array_unique($matches[1]) as $variable) {
          foreach ($ai_variables[$variable] ?? [] as $ai_task_label) {
            $sources[] = $this->t('process variable "@variable" (written by AI task "@ai_task")', ['@variable' => $variable, '@ai_task' => $ai_task_label]);
          }
        }
        preg_match_all('/\[maestro:render_ai_task_entity:([a-z0-9_]+)[:\]]/', (string) $value, $matches);
        foreach (array_unique($matches[1]) as $storage_id) {
          foreach ($ai_storage[$storage_id] ?? [] as $ai_task_label) {
            $sources[] = $this->t('AI storage entity "@storage" (written by AI task "@ai_task")', ['@storage' => $storage_id, '@ai_task' => $ai_task_label]);
          }
        }
        if (!$sources) {
          continue;
        }
        $validation_information_tasks[] = [
          'taskID' => $task['id'],
          'taskLabel' => $task['label'],
          'reason' => $this->t('Input "@input" of the @operation tool "@tool" comes from @sources. Workflow data can steer an AI answer (prompt injection), and this task runs the tool with that answer without anyone reviewing it. Consider an interactive review task before this one.', [
            '@input' => $input_name,
            '@operation' => $definition->getOperation()->getLabel(),
            '@tool' => (string) $definition->getLabel(),
            // Each source is translated markup with its own placeholders
            // already escaped.
            '@sources' => Markup::create(implode(', ', array_map('strval', $sources))),
          ]),
        ];
      }
    }
  }

}
