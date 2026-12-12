<?php

namespace Drupal\maestro_ai_task_vision_example\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;

/**
 * Install time requirements for the maestro_ai_task_vision_example module.
 */
class MaestroAiTaskVisionExampleRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    $requirements = [];
    $default_providers = \Drupal::config('ai.settings')->get('default_providers') ?? [];

    // Check if chat_with_image_vision is one of the default providers
    // configured.
    if (!array_key_exists('chat_with_image_vision', $default_providers)) {
      $requirements['maestro_ai_task_vision_example_requires_ai_setting'] = [
        'title' => t('Maestro AI Task Vision Example Module'),
        'value' => t('Missing'),
        'description' => t('You must configure the AI module to have a Chat with Image Vision provider to install this module.'),
        'severity' => RequirementSeverity::Error,
      ];
    }
    return $requirements;
  }

}
