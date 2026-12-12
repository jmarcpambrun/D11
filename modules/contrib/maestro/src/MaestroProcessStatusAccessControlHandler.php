<?php

namespace Drupal\maestro;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access controller for the Maestro Process Status entity.
 *
 * A status entry belongs to its process, so it follows the process
 * permissions.
 */
class MaestroProcessStatusAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    switch ($operation) {
      case 'view':
        return AccessResult::allowedIfHasPermission($account, 'view maestro process entities');

      case 'update':
        return AccessResult::allowedIfHasPermission($account, 'edit maestro process entities');

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'delete maestro process entities');
    }

    // Unknown operation, no opinion.
    return AccessResult::neutral();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'add maestro process entities');
  }

}
