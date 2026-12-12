<?php

namespace Drupal\gitlab_api;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\gitlab_api\Entity\GitlabServer;
use Drupal\gitlab_api\Exception\GitlabApiException;
use Gitlab\Client;
use Gitlab\Exception\ExceptionInterface as GitlabExceptionInterface;
use Gitlab\ResultPager;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * GitLab API wrapper class.
 *
 * @package Drupal\gitlab_api
 */
class Api {

  /**
   * The GitLab client.
   *
   * @var \Gitlab\Client|null
   */
  protected ?Client $client = NULL;

  /**
   * The GitLab server entity.
   *
   * @var \Drupal\gitlab_api\Entity\GitlabServer|null
   */
  protected ?GitlabServer $server = NULL;

  /**
   * The logger channel.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * Api constructor.
   *
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   */
  public function __construct(LoggerChannelInterface $logger) {
    $this->logger = $logger;
  }

  /**
   * Initialize client and authenticate session.
   *
   * @throws \RuntimeException
   *   If no enabled server is available to work with.
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   If the server has no access token.
   */
  protected function init(): void {
    if ($this->server === NULL) {
      $this->server = GitlabServer::loadDefaultServer();
      $this->client = NULL;
    }
    if ($this->server === NULL) {
      throw new \RuntimeException('No enabled default GitLab server is configured.');
    }
    if ($this->client === NULL) {
      $token = $this->server->getAuthToken() ?? '';
      if ($token === '') {
        throw new GitlabApiException(sprintf('GitLab server %s has no access token.', $this->server->id()));
      }
      $this->client = new Client();
      $this->client->setUrl($this->server->getUrl());
      $this->client->authenticate($token, Client::AUTH_HTTP_TOKEN);
    }
  }

  /**
   * Return the initialized client for the current server.
   *
   * @return \Gitlab\Client
   *   The initialized client.
   *
   * @throws \RuntimeException
   *   If no enabled server is available to work with.
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   If the server has no access token.
   */
  public function getClient(): Client {
    $this->init();
    return $this->client;
  }

  /**
   * Allow to switch between gitlab server.
   *
   * @param string|null $server_id
   *   The GitLab server config entity ID. If omitted, the default server is
   *   used.
   *
   * @throws \InvalidArgumentException
   *   If the given ID does not resolve to an existing server, or if it
   *   resolves to a server that is disabled.
   *
   * @deprecated in gitlab_api:3.0.0 and is removed from gitlab_api:4.0.0. Use
   *   \Drupal\gitlab_api\Service\GitLabApiClientFactory::forServer() instead.
   *
   * @see https://www.drupal.org/project/gitlab_api/issues/3598649
   */
  public function switchServer(?string $server_id = NULL): void {
    @trigger_error('Drupal\gitlab_api\Api::switchServer() is deprecated in gitlab_api:3.0.0 and is removed from gitlab_api:4.0.0. Use \Drupal\gitlab_api\Service\GitLabApiClientFactory::forServer() instead. See https://www.drupal.org/project/gitlab_api/issues/3598649', E_USER_DEPRECATED);
    if ($server_id) {
      $server = GitlabServer::load($server_id);
      if (!$server) {
        throw new \InvalidArgumentException(sprintf('The GitLab server "%s" does not exist.', $server_id));
      }
      if (!$server->status()) {
        throw new \InvalidArgumentException(sprintf('The GitLab server "%s" is disabled.', $server_id));
      }
      $this->server = $server;
    }
    else {
      $this->server = GitlabServer::loadDefaultServer();
    }
    $this->client = NULL;
  }

  /**
   * Creates a new GitLab project.
   *
   * This operates against the default GitLab server; prefer a project-aware
   * client via GitLabApiClientFactory::forProject() for project operations.
   *
   * @param string $namespace
   *   The namespace.
   * @param string $path
   *   The path.
   * @param string $name
   *   The name.
   *
   * @return array
   *   The created project.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   * @throws \InvalidArgumentException
   *   Thrown when GitLab returns no data for the namespace.
   */
  public function createProject(string $namespace, string $path, string $name): array {
    $this->init();

    try {
      $gitlab_namespace = $this->client->namespaces()->show($namespace);
      if (!$gitlab_namespace) {
        throw new \InvalidArgumentException('Invalid namespace');
      }

      return $this->client->projects()->create($name, [
        'namespace_id' => $gitlab_namespace['id'],
        'path' => $path,
      ]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to create the GitLab project: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to create the GitLab project.', 0, $e);
    }
  }

  /**
   * Creates a commit to CRUD file(s) in the repository.
   *
   * @param int $project_id
   *   The project ID.
   * @param string $branch
   *   The branch.
   * @param string $message
   *   The commit message.
   * @param \Drupal\gitlab_api\CommitAction[] $actions
   *   List of commit actions.
   *
   * @return array
   *   The commit details.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function createCommit(int $project_id, string $branch, string $message, array $actions): array {
    $this->init();
    $actionsArray = [];
    foreach ($actions as $action) {
      $actionsArray[] = $action->toArray();
    }
    try {
      return $this->client->repositories()->createCommit($project_id, [
        'branch' => $branch,
        'commit_message' => $message,
        'actions' => $actionsArray,
      ]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to create the GitLab commit: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to create the GitLab commit.', 0, $e);
    }
  }

  /**
   * Create an issue.
   *
   * This operates against the default GitLab server and may ignore a
   * configured project's server and access token; prefer resolving the
   * GitlabProject entity and using GitLabApiClientFactory::forProject().
   *
   * @param int $project_id
   *   The project ID.
   * @param string $title
   *   The issue title.
   * @param string $body
   *   The issue body text.
   * @param int[] $assignee_ids
   *   The list of user ids of assignees.
   * @param \DateTime|null $due_date
   *   The due date.
   * @param array $labels
   *   The issue labels.
   *
   * @return array
   *   The issue.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   *
   * @deprecated in gitlab_api:3.0.0 and is removed from gitlab_api:4.0.0.
   *   Use GitLabApiClientFactory::forProject() instead.
   * @see https://www.drupal.org/project/gitlab_api/issues/3598613
   */
  public function createIssue(int $project_id, string $title, string $body, array $assignee_ids = [], ?\DateTime $due_date = NULL, array $labels = []): array {
    $this->init();
    $params = [
      'title' => $title,
      'description' => $body,
      'assignee_ids' => $assignee_ids,
    ];
    if ($due_date) {
      $params['due_date'] = $due_date->format('Y-m-d');
    }
    if (count($labels) > 0) {
      $params['labels'] = implode(',', $labels);
    }

    try {
      return $this->client->issues()->create($project_id, $params);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to create the GitLab issue: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to create the GitLab issue.', 0, $e);
    }
  }

  /**
   * Gets a list of projects.
   *
   * @param bool $simple
   *   If TRUE, only limited number of fields for each projects get returned.
   * @param bool $includeArchived
   *   If TRUE, also archived projects will be returned.
   * @param array $additionalParams
   *   Optional extra arguments.
   *
   * @return array
   *   The list of projects.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function projects(bool $simple = TRUE, bool $includeArchived = FALSE, array $additionalParams = []): array {
    $this->init();
    $pager = new ResultPager($this->client);
    $params = [
      'simple' => $simple,
      'archived' => FALSE,
    ];
    if ($includeArchived) {
      unset($params['archived']);
    }
    $params += $additionalParams;
    try {
      return $pager->fetchAll($this->client->projects(), 'all', [$params]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab projects: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab projects.', 0, $e);
    }
  }

  /**
   * Gets a project.
   *
   * @param int $project_id
   *   The project ID.
   *
   * @return array
   *   The project.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function project(int $project_id): array {
    $this->init();
    try {
      return $this->client->projects()->show($project_id);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab project @project_id: @message', [
        '@project_id' => $project_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab project.', 0, $e);
    }
  }

  /**
   * Gets a list of project pipelines.
   *
   * @param int $project_id
   *   The project ID.
   * @param array $additionalParams
   *   Optional extra arguments.
   *
   * @return array
   *   The list of project pipelines.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function pipelines(int $project_id, array $additionalParams = []): array {
    $this->init();
    $pager = new ResultPager($this->client);

    $params = [];
    $params += $additionalParams;
    try {
      return $pager->fetchAll($this->client->projects(), 'pipelines', [
        $project_id,
        $params,
      ]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab pipelines: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab pipelines.', 0, $e);
    }
  }

  /**
   * Get a project's pipeline job.
   *
   * @param int $project_id
   *   The project ID.
   * @param int $job_id
   *   The job ID.
   *
   * @return array
   *   The job.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function job(int $project_id, int $job_id): array {
    $this->init();
    try {
      return $this->client->jobs()->show($project_id, $job_id);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab job @job_id of project @project_id: @message', [
        '@job_id' => $job_id,
        '@project_id' => $project_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab job.', 0, $e);
    }
  }

  /**
   * Gets a list of project issues.
   *
   * @param int $project_id
   *   The project ID.
   * @param string|null $state
   *   The state of issues to retrieve, can be "opened" or "closed".
   * @param int|null $assignee_id
   *   The assignee ID.
   * @param array $additionalParams
   *   Optional extra arguments.
   *
   * @return array
   *   The list of project issues.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function issues(int $project_id, ?string $state = NULL, ?int $assignee_id = NULL, array $additionalParams = []): array {
    $this->init();
    $pager = new ResultPager($this->client);
    $params = [];
    if (in_array($state, ['opened', 'closed'])) {
      $params['state'] = $state;
    }
    if ($assignee_id) {
      $params['assignee_id'] = $assignee_id;
    }
    $params += $additionalParams;
    try {
      return $pager->fetchAll($this->client->issues(), 'all', [
        $project_id,
        $params,
      ]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab issues: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab issues.', 0, $e);
    }
  }

  /**
   * Gets a project issue.
   *
   * @param int $project_id
   *   The project ID.
   * @param int $issue_iid
   *   The issue ID.
   *
   * @return array
   *   The issue.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function issue(int $project_id, int $issue_iid): array {
    $this->init();
    try {
      return $this->client->issues()->show($project_id, $issue_iid);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab issue @issue_iid of project @project_id: @message', [
        '@issue_iid' => $issue_iid,
        '@project_id' => $project_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab issue.', 0, $e);
    }
  }

  /**
   * Gets a list of issue links.
   *
   * @param int $project_id
   *   The project ID.
   * @param int $issue_iid
   *   The issue ID.
   *
   * @return array
   *   The issue links.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails.
   */
  public function issueLinks(int $project_id, int $issue_iid): array {
    $this->init();
    $pager = new ResultPager($this->client);
    try {
      return $pager->fetchAll($this->client->issueLinks(), 'all', [
        $project_id,
        $issue_iid,
      ]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to fetch the GitLab issue links: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab issue links.', 0, $e);
    }
  }

  /**
   * Add a topic to a project.
   *
   * @param int $project_id
   *   The project ID.
   * @param string $topic
   *   The topic.
   *
   * @return array
   *   The list of topics after adding the new one.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when fetching or updating the project fails.
   */
  public function addProjectTopic(int $project_id, string $topic): array {
    // ::project() logs and wraps its own failure.
    $project = $this->project($project_id);
    $topics = $project['topics'] ?? [];
    $topics[] = $topic;
    try {
      $this->client->projects()->update($project_id, ['topics' => $topics]);
    }
    catch (ClientExceptionInterface $e) {
      $this->logger->error('Failed to add a topic to the GitLab project @project_id: @message', [
        '@project_id' => $project_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to add the topic to the GitLab project.', 0, $e);
    }
    return $topics;
  }

  /**
   * Receives a project variable.
   *
   * @param int $project_id
   *   The project ID.
   * @param string $key
   *   The variable key.
   *
   * @return array
   *   The project variable, or an empty array if GitLab responds with
   *   404 Not Found.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails for any other reason.
   */
  public function projectVariable(int $project_id, string $key): array {
    $this->init();
    try {
      return $this->client->projects()->variable($project_id, $key);
    }
    catch (ClientExceptionInterface $e) {
      if ($e instanceof GitlabExceptionInterface && $e->getCode() === 404) {
        return [];
      }
      $this->logger->error('Failed to fetch the GitLab variable @key of project @project_id: @message', [
        '@key' => $key,
        '@project_id' => $project_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab project variable.', 0, $e);
    }
  }

  /**
   * Receives a project variable's value.
   *
   * @param int $project_id
   *   The project ID.
   * @param string $key
   *   The variable key.
   *
   * @return string|null
   *   The project variable's value, or NULL if the variable does not exist.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails for any reason other than
   *   404 Not Found.
   */
  public function projectVariableValue(int $project_id, string $key): ?string {
    if ($variable = $this->projectVariable($project_id, $key)) {
      return $variable['value'];
    }
    return NULL;
  }

  /**
   * Receives a group variable.
   *
   * @param int $group_id
   *   The group ID.
   * @param string $key
   *   The variable key.
   *
   * @return array
   *   The group variable, or an empty array if GitLab responds with
   *   404 Not Found.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails for any other reason.
   */
  public function groupVariable(int $group_id, string $key): array {
    $this->init();
    try {
      return $this->client->groups()->variable($group_id, $key);
    }
    catch (ClientExceptionInterface $e) {
      if ($e instanceof GitlabExceptionInterface && $e->getCode() === 404) {
        return [];
      }
      $this->logger->error('Failed to fetch the GitLab variable @key of group @group_id: @message', [
        '@key' => $key,
        '@group_id' => $group_id,
        '@message' => $e->getMessage(),
      ]);
      throw new GitlabApiException('Failed to fetch the GitLab group variable.', 0, $e);
    }
  }

  /**
   * Receives a group variable's value.
   *
   * @param int $group_id
   *   The group ID.
   * @param string $key
   *   The variable key.
   *
   * @return string|null
   *   The group variable's value, or NULL if the variable does not exist.
   *
   * @throws \Drupal\gitlab_api\Exception\GitlabApiException
   *   Thrown when the GitLab API request fails for any reason other than
   *   404 Not Found.
   */
  public function groupVariableValue(int $group_id, string $key): ?string {
    if ($variable = $this->groupVariable($group_id, $key)) {
      return $variable['value'];
    }
    return NULL;
  }

}
