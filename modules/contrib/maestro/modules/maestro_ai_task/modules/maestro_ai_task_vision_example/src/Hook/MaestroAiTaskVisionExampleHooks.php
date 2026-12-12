<?php

namespace Drupal\maestro_ai_task_vision_example\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for maestro_ai_task_vision_example.
 *
 * The batch handler functions listed here stay procedural in
 * maestro_ai_task_vision_example.module: templates store and call them by
 * name.
 */
class MaestroAiTaskVisionExampleHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    // Attach css to our specific expense report form.
    if (
      $form_id == 'webform_submission_maestro_ai_expense_rcpt_complex_add_form' ||
      $form_id == 'webform_submission_maestro_ai_expense_rcpt_complex_edit_form'
    ) {
      $form['#attached']['library'][] = 'maestro_ai_task_vision_example/maestro_ai_task_vision_example_css';
    }
  }

  /**
   * Implements hook_maestro_batch_handlers().
   *
   * Array of function names and help text that will be displayed
   * in the edit task form under the handler field.
   */
  #[Hook('maestro_batch_handlers')]
  public function maestroBatchHandlers(): array {
    return [
      'maestro_ai_task_vision_example_set_webform_composite_value_with_pv' => $this->t('Sets the webform composite field value for Rejection Reason with the "message" process variable value.'),
      'maestro_ai_task_vision_example_set_webform_has_issues_with_pv' => $this->t('Set the webform field for "Has Receipt Issues" with the process variable value'),
      'maestro_ai_task_vision_example_set_webform_value_with_pv' => $this->t('Set the singlular "Rejection Reason" webform field value with the "message" process variable.'),
    ];
  }

}
