<?php

namespace Drupal\maestro_utilities\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for maestro_utilities.
 *
 * The handler functions listed here stay procedural in
 * maestro_utilities.module: templates store and call them by name.
 */
class MaestroUtilitiesHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_maestro_batch_handlers().
   *
   * Array of function names and help text that will be displayed
   * in the edit task form under the handler field.
   */
  #[Hook('maestro_batch_handlers')]
  public function maestroBatchHandlers() {
    return [
      'maestro_dummy_batch_function' => $this->t('Dummy Batch Function. Does nothing. Simulates NOOP.'),
      'maestro_set_process_name' => $this->t('Set a Maestro Process Name to the value stored in the "process_name" variable.'),
    ];
  }

  /**
   * Implements hook_maestro_interactive_handlers().
   *
   * Array of function names and help text that will be displayed
   * in the edit task form under the handler field.
   */
  #[Hook('maestro_interactive_handlers')]
  public function maestroInteractiveHandlers() {
    return [
      'maestro_accept_only_form' => $this->t('Simple review task with a single Complete action button.'),
      'maestro_show_message_form' => $this->t('Requires a process variable called message'),
      'maestro_show_test_message_form' => $this->t('Simple test interactive task that shows the task title as the message.'),
    ];
  }

}
