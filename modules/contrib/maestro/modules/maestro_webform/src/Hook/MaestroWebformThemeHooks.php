<?php

namespace Drupal\maestro_webform\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for maestro_webform.
 */
class MaestroWebformThemeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'webform_handler_maestro_summary' => [
        'variables' => ['settings' => NULL, 'handler' => [], 'status' => NULL],
      ],
    ];
  }

}
