<?php

declare(strict_types=1);

namespace Drupal\ip2country\Hook;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Keeps the optional Rules condition out of core-only condition lists.
 */
final class Ip2CountryConditionHooks {

  /**
   * Constructs the condition hooks.
   */
  public function __construct(private readonly ModuleHandlerInterface $moduleHandler) {}

  /**
   * Implements hook_condition_info_alter().
   */
  #[Hook('condition_info_alter')]
  public function conditionInfoAlter(array &$definitions): void {
    // Drupal 10 can discover the annotation without loading the Rules base
    // class. The condition cannot be instantiated until Rules is enabled.
    if (!$this->moduleHandler->moduleExists('rules')) {
      unset($definitions['ip2country_user_country']);
    }
  }

}
