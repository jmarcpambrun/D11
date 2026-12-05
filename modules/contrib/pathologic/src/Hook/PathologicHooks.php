<?php

namespace Drupal\pathologic\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for pathologic.
 */
class PathologicHooks {

  /**
   * Implements hook_migration_plugins_alter().
   */
  #[Hook('migration_plugins_alter')]
  public function migrationPluginsAlter(array &$migrations) {
    if (isset($migrations['d7_filter_format'])) {
      $migration =& $migrations['d7_filter_format'];
      // Add mapping from pathologic to filter_pathologic for D7 migrations.
      $migration['process']['filters']['process']['id']['map']['pathologic'] = 'filter_pathologic';
    }
  }

}
