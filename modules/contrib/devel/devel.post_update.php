<?php

/**
 * @file
 * Post update functions for Devel.
 */

use Drupal\user\Entity\Role;

/**
 * Grant the new dedicated Devel permissions based on the existing permissions.
 *
 * Devel 5.6.0 adds its own permissions for its settings, the config and state
 * editors, module reinstall, maintenance actions and sensitive information.
 * Roles get them where they had access before, so nothing changes now. Please
 * review your permissions afterwards and revoke what isn't needed, for more
 * safety: especially "Edit configuration via Devel", "Edit state via Devel"
 * and "Reinstall modules via Devel", which should never be granted on
 * production sites.
 *
 * The roles are changed in active config. Export your configuration after
 * running this update, or a later config import reverts it.
 */
function devel_post_update_dedicated_permissions(): string {
  // The permissions that protected the features before, mapped to the new
  // dedicated permissions of these features.
  $map = [
    'administer site configuration' => [
      'administer devel settings',
      'view configuration via devel',
      'edit configuration via devel',
      'edit state via devel',
      'reinstall modules via devel',
      'use devel maintenance actions',
    ],
    'access devel information' => [
      'access sensitive devel information',
      'use devel maintenance actions',
    ],
  ];

  $updated = [];
  foreach (Role::loadMultiple() as $role) {
    if ($role->isAdmin()) {
      continue;
    }
    $changed = FALSE;
    foreach ($map as $old_permission => $new_permissions) {
      if (!$role->hasPermission($old_permission)) {
        continue;
      }
      foreach ($new_permissions as $new_permission) {
        if (!$role->hasPermission($new_permission)) {
          $role->grantPermission($new_permission);
          $changed = TRUE;
        }
      }
    }
    if ($changed) {
      $role->save();
      $updated[] = $role->id();
    }
  }

  if (empty($updated)) {
    return (string) t('No roles needed the new Devel permissions.');
  }

  return (string) t('Granted the new Devel permissions to these roles: @roles. Please review them and revoke what is not needed, especially "Edit configuration via Devel", "Edit state via Devel" and "Reinstall modules via Devel". Export your configuration now, or a later config import reverts these changes.', [
    '@roles' => implode(', ', $updated),
  ]);
}
