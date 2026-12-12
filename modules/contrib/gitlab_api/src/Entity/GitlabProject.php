<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\gitlab_api\Entity\ListBuilder\GitlabProjectListBuilder;
use Drupal\gitlab_api\Form\GitlabProjectDeleteForm;
use Drupal\gitlab_api\Form\GitlabProjectForm;
use Drupal\key\KeyInterface;

/**
 * GitLab Project config entity.
 */
#[ConfigEntityType(
  id: 'gitlab_project',
  label: new TranslatableMarkup('GitLab Project'),
  label_collection: new TranslatableMarkup('GitLab Projects'),
  label_singular: new TranslatableMarkup('GitLab Project'),
  label_plural: new TranslatableMarkup('GitLab Projects'),
  config_prefix: 'gitlab_project',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'uuid' => 'uuid',
    'status' => 'status',
  ],
  handlers: [
    'list_builder' => GitlabProjectListBuilder::class,
    'form' => [
      'add' => GitlabProjectForm::class,
      'edit' => GitlabProjectForm::class,
      'delete' => GitlabProjectDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/services/gitlab-server/projects',
    'add-form' => '/admin/config/services/gitlab-server/projects/add',
    'edit-form' => '/admin/config/services/gitlab-server/projects/{gitlab_project}',
    'delete-form' => '/admin/config/services/gitlab-server/projects/{gitlab_project}/delete',
  ],
  admin_permission: 'administer gitlab_project',
  label_count: [
    'singular' => '@count GitLab project',
    'plural' => '@count GitLab projects',
  ],
  config_export: [
    'id',
    'label',
    'server',
    'gitlab_project_id',
    'gitlab_project_path',
    'access_token_source',
    'access_token_key',
    'webhook_secret_keys',
    'webhook_signing_keys',
    'require_webhook_signature',
    'maintainers',
    'dispatch_confidential_events',
    'status',
  ],
)]
final class GitlabProject extends ConfigEntityBase implements GitlabProjectInterface {

  public const TOKEN_SOURCE_SERVER = 'server';
  public const TOKEN_SOURCE_KEY = 'key';

  /**
   * The project machine name.
   */
  protected string $id;

  /**
   * Human-readable label.
   */
  protected string $label = '';

  /**
   * The GitLab Server entity ID this project belongs to.
   */
  protected string $server = '';

  /**
   * Numeric GitLab project ID.
   */
  protected int $gitlab_project_id = 0;

  /**
   * GitLab project path with namespace (e.g. "group/project").
   */
  protected string $gitlab_project_path = '';

  /**
   * Where the access token comes from: 'server' (inherit) or 'key' (override).
   */
  protected string $access_token_source = self::TOKEN_SOURCE_SERVER;

  /**
   * Key entity ID used as the GitLab personal/project access token.
   */
  protected string $access_token_key = '';

  /**
   * Key entity IDs whose values are accepted as webhook secrets.
   *
   * @var string[]
   */
  protected array $webhook_secret_keys = [];

  /**
   * Key entity IDs whose values are accepted as webhook signing tokens.
   *
   * @var string[]
   */
  protected array $webhook_signing_keys = [];

  /**
   * Whether webhooks without a valid signature are rejected.
   */
  protected bool $require_webhook_signature = FALSE;

  /**
   * GitLab usernames of project maintainers.
   *
   * @var string[]
   */
  protected array $maintainers = [];

  /**
   * Whether confidential events are dispatched.
   *
   * These are events of confidential issues, of comments on them and of
   * internal comments on any issue or merge request.
   */
  protected bool $dispatch_confidential_events = FALSE;

  /**
   * {@inheritdoc}
   */
  public function getServerId(): string {
    return $this->server;
  }

  /**
   * {@inheritdoc}
   */
  public function getServer(): ?GitlabServer {
    if ($this->server === '') {
      return NULL;
    }
    return GitlabServer::load($this->server);
  }

  /**
   * {@inheritdoc}
   */
  public function isOperational(): bool {
    if (!$this->status()) {
      return FALSE;
    }
    $server = $this->getServer();
    return $server !== NULL && $server->status();
  }

  /**
   * {@inheritdoc}
   */
  public function getGitLabProjectId(): int {
    return $this->gitlab_project_id;
  }

  /**
   * {@inheritdoc}
   */
  public function getGitLabProjectPath(): string {
    return $this->gitlab_project_path;
  }

  /**
   * {@inheritdoc}
   */
  public function getAccessTokenSource(): string {
    return $this->access_token_source ?: self::TOKEN_SOURCE_SERVER;
  }

  /**
   * {@inheritdoc}
   */
  public function getAccessTokenKeyId(): string {
    return $this->access_token_key;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveAccessToken(): string {
    if (!$this->isOperational()) {
      return '';
    }
    if ($this->getAccessTokenSource() === self::TOKEN_SOURCE_KEY) {
      return $this->resolveKey($this->access_token_key);
    }
    $server = $this->getServer();
    return $server !== NULL ? (string) $server->getAuthToken() : '';
  }

  /**
   * {@inheritdoc}
   */
  public function getWebhookSecretKeyIds(): array {
    return $this->webhook_secret_keys;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveWebhookSecrets(): array {
    return array_values(array_filter(array_map(
      fn (string $id) => $this->resolveKey($id),
      $this->webhook_secret_keys
    )));
  }

  /**
   * {@inheritdoc}
   */
  public function getWebhookSigningKeyIds(): array {
    return $this->webhook_signing_keys;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveWebhookSigningTokens(): array {
    return array_values(array_filter(array_map(
      fn (string $id) => $this->resolveKey($id),
      $this->webhook_signing_keys
    )));
  }

  /**
   * {@inheritdoc}
   */
  public function isWebhookSignatureRequired(): bool {
    return $this->require_webhook_signature;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaintainers(): array {
    return $this->maintainers;
  }

  /**
   * {@inheritdoc}
   */
  public function dispatchesConfidentialEvents(): bool {
    return $this->dispatch_confidential_events;
  }

  /**
   * {@inheritdoc}
   *
   * The webhook secret and signing token Key IDs are stored as plain lists.
   * This holds whether they come from the multi-selects of the project form,
   * which submit maps keyed by Key ID, from the entity API or from a config
   * import.
   */
  public function preSave(EntityStorageInterface $storage): void {
    $this->webhook_secret_keys = array_values($this->webhook_secret_keys);
    $this->webhook_signing_keys = array_values($this->webhook_signing_keys);
    parent::preSave($storage);
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();

    if ($server = $this->getServer()) {
      $this->addDependency('config', $server->getConfigDependencyName());
    }

    $keyStorage = \Drupal::entityTypeManager()->getStorage('key');
    if ($this->getAccessTokenSource() === self::TOKEN_SOURCE_KEY && $this->access_token_key !== '') {
      if ($key = $keyStorage->load($this->access_token_key)) {
        $this->addDependency('config', $key->getConfigDependencyName());
      }
    }
    foreach ([...$this->webhook_secret_keys, ...$this->webhook_signing_keys] as $keyId) {
      if ($keyId !== '' && ($key = $keyStorage->load($keyId))) {
        $this->addDependency('config', $key->getConfigDependencyName());
      }
    }

    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * A removed webhook secret or signing token Key is dropped from its list,
   * the project stays enabled. A required signature stays required, so with
   * no signing token left every webhook is rejected. A removed access token
   * Key disables the project instead of falling back to the server token.
   * Removing the server is not handled, so the project is deleted with it.
   */
  public function onDependencyRemoval(array $dependencies): bool {
    $changed = parent::onDependencyRemoval($dependencies);

    $removedKeyIds = [];
    foreach ($dependencies['config'] ?? [] as $entity) {
      if ($entity instanceof KeyInterface) {
        $removedKeyIds[] = $entity->id();
      }
    }
    if ($removedKeyIds === []) {
      return $changed;
    }

    $webhookSecretKeys = array_values(array_diff($this->webhook_secret_keys, $removedKeyIds));
    if (count($webhookSecretKeys) !== count($this->webhook_secret_keys)) {
      $this->webhook_secret_keys = $webhookSecretKeys;
      $changed = TRUE;
    }

    $webhookSigningKeys = array_values(array_diff($this->webhook_signing_keys, $removedKeyIds));
    if (count($webhookSigningKeys) !== count($this->webhook_signing_keys)) {
      $this->webhook_signing_keys = $webhookSigningKeys;
      $changed = TRUE;
    }

    if ($this->getAccessTokenSource() === self::TOKEN_SOURCE_KEY && in_array($this->access_token_key, $removedKeyIds, TRUE)) {
      $this->access_token_key = '';
      $this->disable();
      $changed = TRUE;
    }

    return $changed;
  }

  /**
   * Resolves a Key entity ID to its plaintext value.
   */
  private function resolveKey(string $id): string {
    if ($id === '') {
      return '';
    }
    /** @var \Drupal\key\KeyRepositoryInterface $repo */
    $repo = \Drupal::service('key.repository');
    $key = $repo->getKey($id);
    return $key ? (string) $key->getKeyValue() : '';
  }

}
