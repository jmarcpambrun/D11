<?php

namespace Drupal\maestro_taskconsole\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Theme hook implementations for maestro_taskconsole.
 */
class MaestroTaskconsoleThemeHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'maestro_exposed_form' => [
        'render element' => 'form',
      ],
      // Retained for existing theme overrides.
      'taskconsole_status_bar' => [
        'variables' => ['stage_count' => 0, 'stage_messages' => [], 'current_stage' => 0, 'current_stage_message' => ''],
      ],
      'taskconsole_views' => [
        'variables' => ['task_information' => '', 'title' => '', 'view_id' => '', 'item_count' => NULL],
      ],
      'maestro_taskconsole_milestones' => [
        'variables' => ['steps' => [], 'summary' => ''],
      ],
      'maestro_taskconsole_execution' => [
        'render element' => 'element',
        'initial preprocess' => static::class . ':preprocessMaestroTaskconsoleExecution',
      ],
    ];
  }

  /**
   * Prepares variables for the maestro_taskconsole_execution template.
   *
   * Default template: maestro-taskconsole-execution.html.twig.
   *
   * Prepares the execution wrapper around the already rendered original form.
   *
   * @param array $variables
   *   An associative array containing:
   *   - element: The form element being wrapped.
   */
  public function preprocessMaestroTaskconsoleExecution(array &$variables): void {
    $element = $variables['element'];
    $variables['children'] = $element['#children'];
    $variables['task_context'] = $element['#maestro_taskconsole_context'];
    $variables['modal'] = $element['#maestro_taskconsole_modal'];
    $variables['return_link'] = $element['#maestro_taskconsole_return'];
    $variables['milestones'] = $element['#maestro_taskconsole_milestones'];
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view.
   */
  #[Hook('preprocess_views_view')]
  public function preprocessViewsView(array &$variables): void {
    $reports = [
      'maestro_outstanding_tasks' => ['maestro_outstanding_tasks'],
      'maestro_all_in_production_tasks' => ['maestro_all_active_tasks_lean', 'maestro_all_active_tasks_full'],
    ];
    $view_id = $variables['view']->id();
    if (isset($reports[$view_id]) && in_array($variables['view']->current_display, $reports[$view_id], TRUE)) {
      $variables['attributes']['class'][] = 'maestro-task-report';
      $variables['attributes']['class'][] = $view_id === 'maestro_outstanding_tasks' ? 'maestro-outstanding-tasks' : 'maestro-active-workflows';
      $variables['view']->element['#attached']['library'][] = 'maestro_taskconsole/outstanding_tasks';
      return;
    }
    if ($view_id === 'maestro_all_flows') {
      $variables['attributes']['class'][] = 'maestro-all-flows';
      $variables['attributes']['class'][] = 'maestro-task-report';
      $variables['view']->element['#attached']['library'][] = 'maestro_taskconsole/outstanding_tasks';
    }
    if (!in_array($view_id, ['maestro_views_based_task_console', 'maestro_all_flows'], TRUE)) {
      return;
    }
    $variables['attributes']['class'][] = 'maestro-views-taskconsole';
    $variables['view']->element['#attached']['library'][] = 'maestro_taskconsole/views_taskconsole';
    // Respect empty-state content configured by site builders.
    if (empty($variables['rows']) && empty($variables['empty'])) {
      $variables['empty'] = ['#markup' => $view_id === 'maestro_all_flows' ? $this->t('No processes to display. Try changing your filters.') : $this->t('No tasks to display. Try changing your filters.')];
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view_table.
   */
  #[Hook('preprocess_views_view_table')]
  public function preprocessViewsViewTable(array &$variables): void {
    $view = $variables['view'];
    $displays = [
      'maestro_outstanding_tasks' => ['maestro_outstanding_tasks'],
      'maestro_all_in_production_tasks' => ['maestro_all_active_tasks_lean', 'maestro_all_active_tasks_full'],
    ];
    if ($view->id() === 'maestro_all_flows' || (isset($displays[$view->id()]) && in_array($view->current_display, $displays[$view->id()], TRUE))) {
      $variables['attributes']['class'][] = 'maestro-report-table';
    }
    if (in_array($view->id(), ['maestro_views_based_task_console', 'maestro_all_flows'], TRUE) || (isset($displays[$view->id()]) && in_array($view->current_display, $displays[$view->id()], TRUE))) {
      $variables['attributes']['class'][] = 'maestro-sortable-table';
    }
    if ($view->id() === 'maestro_completed_tasks') {
      $variables['attributes']['class'][] = 'maestro-detail-table';
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for maestro_exposed_form.
   *
   * Prepares the shared filter template without theme-specific layout
   * wrappers.
   */
  #[Hook('preprocess_maestro_exposed_form')]
  public function preprocessMaestroExposedForm(array &$variables): void {
    // Preserve the labels and help text configured by Views.
    foreach ($variables['form']['#info'] ?? [] as $info) {
      foreach (['label' => '#title', 'description' => '#description'] as $key => $property) {
        if (!empty($info[$key])) {
          $variables['form'][$info['value']][$property] = $info[$key];
        }
      }
    }
  }

}
