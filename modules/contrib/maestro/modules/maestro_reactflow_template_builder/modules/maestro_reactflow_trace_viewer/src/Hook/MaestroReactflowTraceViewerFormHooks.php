<?php

namespace Drupal\maestro_reactflow_trace_viewer\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Form hook implementations for maestro_reactflow_trace_viewer.
 */
class MaestroReactflowTraceViewerFormHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_form_FORM_ID_alter() for maestro_trace_form.
   *
   * Adds a link to the visual (ReactFlow-overlaid) trace view alongside the
   * existing HTML-table trace, without modifying MaestroTrace.php.
   */
  #[Hook('form_maestro_trace_form_alter')]
  public function formMaestroTraceFormAlter(array &$form, FormStateInterface $form_state, $form_id): void {
    $processID = $form['process_id']['#default_value'] ?? NULL;
    if (!$processID) {
      return;
    }
    $form['maestro_reactflow_trace_viewer_link'] = [
      '#type' => 'link',
      '#title' => $this->t('View Visual Trace'),
      '#url' => Url::fromRoute('maestro_reactflow_trace_viewer.view', ['processID' => $processID]),
      '#attributes' => ['class' => ['button']],
      '#weight' => -100,
    ];
  }

}
