<?php

namespace Drupal\gitlab_api\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for gitlab_api.
 */
class GitlabApiHooks {

  /**
   * Constructs the hook implementations.
   */
  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Purges idempotency rows older than 600s (10-minute TTL).
   */
  #[Hook('cron')]
  public function cron(): void {
    if ($this->database->schema()->tableExists('gitlab_seen_event')) {
      $this->database->delete('gitlab_seen_event')
        ->condition('seen_at', time() - 600, '<')
        ->execute();
    }
  }

}
