<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Runtime requirements for gitlab_api.
 */
class GitlabApiRequirements {

  use StringTranslationTrait;

  /**
   * Constructs the requirements hook implementation.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * Detects auth_token values that survive the 9003 migration via runtime
   * config overrides (typically `$config[...][auth_token]` in settings.php).
   *
   * gitlab_api_update_9003() can only see and clean the *stored* config layer.
   * If a site additionally sets the token via a config override, the override
   * is applied at read-time and is invisible to update hooks. After the
   * migration the override is dead - nothing in the module reads `auth_token`
   * any more - but the secret still sits in plaintext on disk where a future
   * maintainer might assume it's wired up. Surface that via the status report
   * so it can be cleaned up by hand.
   *
   * @todo Remove this check once all known sites have cleaned up their
   *   overrides. Target: gitlab_api 4.x.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $requirements = [];

    $stale = [];
    foreach ($this->configFactory->listAll('gitlab_api.gitlab_server.') as $configName) {
      $config = $this->configFactory->get($configName);
      $effective = $config->get('auth_token');
      $stored = $config->getOriginal('auth_token', FALSE);
      if ($stored === NULL && $effective !== NULL && $effective !== '') {
        $stale[] = $configName;
      }
    }

    if (count($stale) > 0) {
      $requirements['gitlab_api_orphan_auth_token'] = [
        'title' => $this->t('GitLab API: orphaned auth_token override'),
        'value' => $this->t('Found on @count config object(s).', ['@count' => count($stale)]),
        'description' => $this->t("A runtime config override (typically <code>\$config[...]['auth_token']</code> in <code>settings.php</code>) still exposes an inline GitLab token on: %list. The token has already been migrated to a Key entity, so the override has no effect - but it should be removed so the secret is no longer stored in plaintext on disk.", [
          '%list' => implode(', ', $stale),
        ]),
        'severity' => RequirementSeverity::Warning,
      ];
    }

    return $requirements;
  }

}
