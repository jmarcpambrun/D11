<?php

namespace Drupal\maestro_taskconsole\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Form hook implementations for maestro_taskconsole.
 */
class MaestroTaskconsoleFormHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    // Run after all form alters, including the Maestro Webform integration.
    $form['#after_build'][] = 'maestro_taskconsole_execution_after_build';
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if (!$view) {
      return;
    }
    $reports = [
      'maestro_outstanding_tasks' => ['maestro_outstanding_tasks'],
      'maestro_all_in_production_tasks' => ['maestro_all_active_tasks_lean', 'maestro_all_active_tasks_full'],
    ];
    $report = isset($reports[$view->id()]) && in_array($view->current_display, $reports[$view->id()], TRUE);
    if ($report || in_array($view->id(), ['maestro_views_based_task_console', 'maestro_all_flows'], TRUE)) {
      $form['#theme'] = 'maestro_exposed_form';
      $form['#attributes']['class'][] = 'maestro-filters';
      if ($report) {
        $form['#attributes']['class'][] = 'maestro-filters--report';
      }
      $form['#attached']['library'][] = 'maestro_taskconsole/view_filters';
      if ($report || $view->id() === 'maestro_all_flows') {
        // Use the display URL rather than the current request, which may be
        // /views/ajax after filtering. Omit filters, sorting, and pager
        // arguments.
        $form['actions']['reset'] = [
          '#type' => 'link',
          '#title' => $this->t('Reset'),
          '#url' => $view->getUrl()->setOption('query', []),
          '#attributes' => ['class' => ['maestro-filters__reset']],
          '#weight' => 10,
        ];
      }
    }
  }

}
