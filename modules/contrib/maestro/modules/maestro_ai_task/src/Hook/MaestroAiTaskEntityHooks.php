<?php

namespace Drupal\maestro_ai_task\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Entity hook implementations for maestro_ai_task.
 */
class MaestroAiTaskEntityHooks {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_entity_delete().
   */
  #[Hook('entity_delete')]
  public function entityDelete(EntityInterface $entity): void {
    // If this is our maestro process entity.
    if ($entity->getEntityTypeId() == 'maestro_process') {
      // Delete all of the AI storage entities associated with this process.
      $process_id = $entity->process_id->value ?? NULL;
      if ($process_id) {
        $storage = $this->entityTypeManager->getStorage('maestro_ai_storage');
        $entity_ids = $storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('process_id', $process_id)
          ->execute();
        if (count($entity_ids)) {
          foreach ($storage->loadMultiple($entity_ids) as $storage_entity) {
            $storage_entity->delete();
          }
        }
      }
    }
  }

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    // If this is our maestro template entity.
    if ($entity->getEntityTypeId() == 'maestro_template') {
      // Check each task in the template for AI tasks and force set some of the
      // core values if they've not been set.
      $tasks = $entity->get('tasks') ?? [];
      foreach ($tasks as $task_id => $task) {
        if (($task['tasktype'] ?? '') == 'MaestroAITask') {
          // Check if 'ai_prompt' is set. If not, set it to the base prompt.
          if (!isset($task['data']['ai']['ai_prompt'])) {
            $base_prompt = $this->configFactory->get('maestro_ai_task.settings')->get('base_prompt');
            if (empty($base_prompt)) {
              $base_prompt = 'You are a knowledgeable and helpful office administrator who reviews documents.';
            }
            $tasks[$task_id]['data']['ai']['ai_prompt'] = $base_prompt;
            $entity->tasks = $tasks;
          }
        }
      }
    }
  }

}
