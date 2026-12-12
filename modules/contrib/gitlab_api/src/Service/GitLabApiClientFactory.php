<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Service;

use Drupal\gitlab_api\Entity\GitlabProjectInterface;
use Drupal\gitlab_api\Entity\GitlabServer;
use Drupal\gitlab_api\Exception\GitlabApiException;
use Gitlab\Client;

/**
 * Builds a fresh GitLab API client for a project or a server.
 *
 * Every client is new and shares no state with other consumers, unlike the
 * client of the shared gitlab_api.api service.
 *
 * Bearer auth (`Authorization: Bearer <token>`) is used instead of
 * PRIVATE-TOKEN. PATs work for both REST and GraphQL via Bearer, but GitLab
 * rejects PRIVATE-TOKEN for some GraphQL mutations (notably workItemUpdate
 * with statusWidget). Bearer is the safe default.
 */
class GitLabApiClientFactory {

  /**
   * Returns an authenticated REST client for the given project.
   *
   * No client is built for a project that is not operational or whose server
   * has no URL. The client library would otherwise fall back to
   * https://gitlab.com and send the project token there.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   When the project is disabled, has no or a missing or disabled server,
   *   its server has no URL, or it resolves no access token.
   */
  public function forProject(GitlabProjectInterface $project): Client {
    if (!$project->isOperational()) {
      throw new GitlabApiException(sprintf('GitLab project %s is not operational: %s.', $project->id(), $this->inoperableReason($project)));
    }
    $baseUrl = $project->getServer()?->getBaseUrl() ?? '';
    if ($baseUrl === '') {
      throw new GitlabApiException(sprintf('GitLab project %s cannot be used: server %s has no URL.', $project->id(), $project->getServerId()));
    }
    $token = $project->resolveAccessToken();
    if ($token === '') {
      throw new GitlabApiException(sprintf('GitLab project %s cannot be used: it has no access token.', $project->id()));
    }
    $client = new Client();
    $client->setUrl($baseUrl);
    $client->authenticate($token, Client::AUTH_OAUTH_TOKEN);
    return $client;
  }

  /**
   * Returns an authenticated REST client for the given GitLab server.
   *
   * No client is built for a server that has no URL or no access token. The
   * client library would otherwise fall back to https://gitlab.com.
   *
   * @param string|null $server_id
   *   The GitLab server config entity ID. NULL or an empty string selects the
   *   enabled default server.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   When the server does not exist or is disabled, there is no enabled
   *   default server, or the server has no URL or no access token.
   */
  public function forServer(?string $server_id = NULL): Client {
    if ($server_id === NULL || $server_id === '') {
      $server = GitlabServer::loadDefaultServer();
      if ($server === NULL) {
        throw new GitlabApiException('No enabled default GitLab server is configured.');
      }
    }
    else {
      $server = GitlabServer::load($server_id);
      if ($server === NULL) {
        throw new GitlabApiException(sprintf('GitLab server %s does not exist.', $server_id));
      }
      if (!$server->status()) {
        throw new GitlabApiException(sprintf('GitLab server %s is disabled.', $server_id));
      }
    }
    $baseUrl = $server->getBaseUrl();
    if ($baseUrl === '') {
      throw new GitlabApiException(sprintf('GitLab server %s has no URL.', $server->id()));
    }
    $token = $server->getAuthToken() ?? '';
    if ($token === '') {
      throw new GitlabApiException(sprintf('GitLab server %s has no access token.', $server->id()));
    }
    $client = new Client();
    $client->setUrl($baseUrl);
    $client->authenticate($token, Client::AUTH_OAUTH_TOKEN);
    return $client;
  }

  /**
   * Returns a GraphQL client backed by the same auth as forProject().
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   When forProject() refuses the project.
   */
  public function graphqlForProject(GitlabProjectInterface $project): GitLabGraphQLClient {
    return new GitLabGraphQLClient($this->forProject($project));
  }

  /**
   * Explains why a project is not operational.
   */
  private function inoperableReason(GitlabProjectInterface $project): string {
    if (!$project->status()) {
      return 'the project is disabled';
    }
    $serverId = $project->getServerId();
    if ($serverId === '') {
      return 'no server is configured';
    }
    return $project->getServer() === NULL
      ? sprintf('server %s does not exist', $serverId)
      : sprintf('server %s is disabled', $serverId);
  }

}
