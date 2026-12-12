<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Interface for GitLab Project config entities.
 */
interface GitlabProjectInterface extends ConfigEntityInterface {

  /**
   * Returns the GitLab Server config entity ID this project belongs to.
   */
  public function getServerId(): string;

  /**
   * Returns the GitLab Server config entity, if it exists.
   */
  public function getServer(): ?GitlabServer;

  /**
   * Returns whether the project and its bound server are both enabled.
   */
  public function isOperational(): bool;

  /**
   * Returns the numeric GitLab project ID.
   */
  public function getGitLabProjectId(): int;

  /**
   * Returns the GitLab project path with namespace (e.g. "group/project").
   */
  public function getGitLabProjectPath(): string;

  /**
   * Returns the access-token source: 'server' (inherit) or 'key' (per project).
   */
  public function getAccessTokenSource(): string;

  /**
   * Returns the per-project access-token Key entity ID, if any.
   */
  public function getAccessTokenKeyId(): string;

  /**
   * Returns the resolved access token (server's auth_token or Key value).
   *
   * A project that is not operational resolves to an empty string, whatever
   * its access-token source.
   */
  public function resolveAccessToken(): string;

  /**
   * Returns the configured webhook secret Key entity IDs.
   *
   * @return string[]
   *   List of values, in declaration order.
   */
  public function getWebhookSecretKeyIds(): array;

  /**
   * Returns resolved webhook secret values (in declaration order).
   *
   * @return string[]
   *   List of values, in declaration order.
   */
  public function resolveWebhookSecrets(): array;

  /**
   * Returns the configured webhook signing token Key entity IDs.
   *
   * @return string[]
   *   List of values, in declaration order.
   */
  public function getWebhookSigningKeyIds(): array;

  /**
   * Returns resolved webhook signing tokens (in declaration order).
   *
   * Keys that no longer exist or hold no value are skipped.
   *
   * @return string[]
   *   List of values, in declaration order.
   */
  public function resolveWebhookSigningTokens(): array;

  /**
   * Returns whether webhooks must carry a valid signature.
   *
   * When TRUE, a webhook is rejected unless it is signed with one of the
   * signing tokens. The X-Gitlab-Token header is then never accepted alone.
   */
  public function isWebhookSignatureRequired(): bool;

  /**
   * Returns the configured maintainer GitLab usernames.
   *
   * @return string[]
   *   List of values, in declaration order.
   */
  public function getMaintainers(): array;

  /**
   * Returns whether confidential issue and comment events are dispatched.
   *
   * GitLab sends confidential issues as "Confidential Issue Hook". It sends
   * comments on confidential issues, and internal comments on any issue or
   * merge request, as "Confidential Note Hook". When this returns TRUE, they
   * are dispatched like the regular issue and comment events.
   */
  public function dispatchesConfidentialEvents(): bool;

}
