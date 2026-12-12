<?php

namespace Drupal\maestro_trace_archive\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Hook implementations for maestro_trace_archive.
 *
 * The snapshot and pruning helpers stay in maestro_trace_archive.module:
 * MaestroEngine::deleteProcess() calls
 * _maestro_trace_archive_delete_process_snapshots() directly.
 */
class MaestroTraceArchiveHooks {

  public function __construct(
    protected LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $deleted = _maestro_trace_archive_prune();
    if ($deleted) {
      $this->loggerFactory->get('maestro_trace_archive')->info('Pruned @count trace snapshots.', ['@count' => $deleted]);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for maestro_process.
   */
  #[Hook('maestro_process_delete')]
  public function maestroProcessDelete(EntityInterface $entity): void {
    _maestro_trace_archive_delete_process_snapshots($entity->id());
  }

  /**
   * Implements hook_maestro_pre_task_execute().
   */
  #[Hook('maestro_pre_task_execute')]
  public function maestroPreTaskExecute($queueID, $processID, $taskID): void {
    _maestro_trace_archive_take_snapshot($queueID, $processID, $taskID, 'before');
  }

  /**
   * Implements hook_maestro_post_task_execute().
   */
  #[Hook('maestro_post_task_execute')]
  public function maestroPostTaskExecute($queueID, $processID, $taskID): void {
    _maestro_trace_archive_take_snapshot($queueID, $processID, $taskID, 'after');
  }

}
