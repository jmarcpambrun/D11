<?php

namespace Drupal\gitlab_api\Plugin\WebformHandler;

use Drupal\Component\Datetime\DateTimePlus;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\gitlab_api\Entity\GitlabProject;
use Drupal\gitlab_api\Entity\GitlabProjectInterface;
use Drupal\gitlab_api\Event\CreateIssue as CreateIssueEvent;
use Drupal\gitlab_api\GitLabEvents;
use Drupal\gitlab_api\QuickActions;
use Drupal\gitlab_api\Service\GitLabApiClientFactory;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Webform submission handler to create a new GitLab issue.
 *
 * @WebformHandler(
 *   id = "gitlab_api_create_issue",
 *   label = @Translation("Create Issue"),
 *   category = @Translation("GitLab"),
 *   description = @Translation("Create a new GitLab issue."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_UNLIMITED,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 *   tokens = TRUE,
 * )
 */
final class CreateIssue extends WebformHandlerBase {

  /**
   * Result-storage JSON reserved data key.
   */
  protected const RESERVED_JSON_KEY = 'gitlab_api_issue_json';

  /**
   * Result-storage URL reserved data key.
   */
  protected const RESERVED_URL_KEY = 'gitlab_api_issue_url';

  /**
   * Project source: one project selected in the handler configuration.
   */
  public const PROJECT_SOURCE_STATIC = 'static';

  /**
   * Project source: the project ID is the result of a token per submission.
   */
  public const PROJECT_SOURCE_TOKEN = 'token';

  /**
   * The project-aware GitLab client factory.
   *
   * @var \Drupal\gitlab_api\Service\GitLabApiClientFactory
   */
  protected GitLabApiClientFactory $clientFactory;

  /**
   * The event dispatcher.
   *
   * @var \Symfony\Component\EventDispatcher\EventDispatcherInterface
   */
  protected EventDispatcherInterface $eventDispatcher;

  /**
   * The logger channel.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): CreateIssue {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->clientFactory = $container->get('gitlab_api.client_factory');
    $instance->eventDispatcher = $container->get('event_dispatcher');
    $instance->logger = $container->get('logger.factory')->get('gitlab_api');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'project_source' => self::PROJECT_SOURCE_STATIC,
      'project_id' => '',
      'project_token' => '',
      'allowed_projects' => [],
      'title' => '',
      'description' => '',
      'assignee_ids' => [],
      'due_date' => '',
      'labels' => [],
      'store_results' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getSummary() {
    $summary = [];
    $settings = $this->getSettings();

    $token_mode = $settings['project_source'] === self::PROJECT_SOURCE_TOKEN;
    if ($token_mode ? $settings['project_token'] !== '' : $settings['project_id'] !== '') {
      if ($token_mode) {
        $summary[] = $this->t('Create an issue in the configured project selected by the token %token', [
          '%token' => $settings['project_token'],
        ]);
        $summary[] = !empty($settings['allowed_projects'])
          ? $this->t('Allowed projects: %projects', [
            // Each label is escaped markup already.
            '%projects' => Markup::create(implode(', ', array_map(fn (string $id): string => (string) $this->projectLabel($id), $settings['allowed_projects']))),
          ])
          : $this->t('Allowed projects: none, so no issue is created. Allow at least one project.');
      }
      else {
        $summary[] = $this->t('Create an issue in project %project', [
          '%project' => $this->projectLabel($settings['project_id']),
        ]);
      }

      $summary[] = $this->t('With a title like %title', [
        '%title' => $settings['title'],
      ]);

      $summary[] = !empty($settings['assignee_ids'])
        ? $this->t('With assignees: %ids', ['%ids' => implode(' ', $settings['assignee_ids'])])
        : $this->t('Without any assignees');

      $summary[] = !empty($settings['due_date'])
        ? $this->t('Due %due_date', ['%due_date' => $settings['due_date']])
        : $this->t('Without a due date');

      $summary[] = !empty($settings['labels'])
        ? $this->t('With labels: %labels', ['%labels' => implode(' ', $settings['labels'])])
        : $this->t('Without any labels');

      $summary[] = $settings['store_results']
        ? $this->t('Store the issue JSON and URL with the submission')
        : $this->t('Do not store the issue response');
    }
    else {
      $summary[] = $this->t('Not configured');
    }

    return [
      '#theme' => 'item_list',
      '#items' => $summary,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    // Only enabled projects are offered. A stored project that has since been
    // disabled or deleted stays listed, marked as such: dropping it would hide
    // the stored value and silently replace it on the next save.
    $enabled_options = [];
    /** @var \Drupal\gitlab_api\Entity\GitlabProjectInterface $project */
    foreach ($this->entityTypeManager->getStorage('gitlab_project')->loadByProperties(['status' => TRUE]) as $id => $project) {
      $enabled_options[$id] = $this->projectLabel($project);
    }
    natcasesort($enabled_options);

    $project_id = (string) $this->configuration['project_id'];
    $project_options = $enabled_options;
    if ($project_id !== '' && !isset($project_options[$project_id])) {
      $project_options[$project_id] = $this->projectLabel($project_id);
    }
    $allowed_options = $enabled_options;
    foreach ($this->configuration['allowed_projects'] as $allowed_id) {
      if (!isset($allowed_options[$allowed_id])) {
        $allowed_options[$allowed_id] = $this->projectLabel($allowed_id);
      }
    }

    $static_state = [':input[name="settings[project_source]"]' => ['value' => self::PROJECT_SOURCE_STATIC]];
    $token_state = [':input[name="settings[project_source]"]' => ['value' => self::PROJECT_SOURCE_TOKEN]];
    $form['project_source'] = [
      '#type' => 'radios',
      '#title' => $this->t('GitLab project source'),
      '#options' => [
        self::PROJECT_SOURCE_STATIC => $this->t('A configured project selected here'),
        self::PROJECT_SOURCE_TOKEN => $this->t('A configured project selected by a token for each submission'),
      ],
      '#required' => TRUE,
      '#default_value' => $this->configuration['project_source'],
    ];
    $form['project_id'] = [
      '#type' => 'select',
      '#title' => $this->t('GitLab project'),
      '#description' => $this->t('The configured GitLab project to create the issue in. The project determines the server and access token used.'),
      '#options' => $project_options,
      '#empty_option' => $this->t('- Select -'),
      '#default_value' => $project_id,
      '#states' => [
        'visible' => $static_state,
        'required' => $static_state,
      ],
    ];
    $form['project_token'] = [
      '#type' => 'textfield',
      '#title' => $this->t('GitLab project token'),
      '#description' => $this->t('A token that resolves to the machine name of a configured GitLab project, for example a select element whose option values are project machine names. Numeric GitLab project IDs, paths and any other value are rejected and no issue is created.'),
      '#default_value' => $this->configuration['project_token'],
      '#states' => [
        'visible' => $token_state,
        'required' => $token_state,
      ],
    ];
    $form['allowed_projects'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Allowed GitLab projects'),
      '#description' => $this->t('The projects the token may select. Check at least one. Projects configured later are not allowed until they are checked here. The selected project must also be enabled and on an enabled server.'),
      '#options' => $allowed_options,
      '#default_value' => $this->configuration['allowed_projects'],
      '#states' => [
        'visible' => $token_state,
        'required' => $token_state,
      ],
    ];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Issue title'),
      '#required' => TRUE,
      '#default_value' => $this->configuration['title'],
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Issue description'),
      '#required' => TRUE,
      '#default_value' => $this->configuration['description'],
    ];
    $form['assignee_ids'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Assignee IDs'),
      '#description' => $this->t('A comma-separated list of GitLab user identifiers (integers).'),
      '#required' => FALSE,
      '#default_value' => implode(', ', $this->configuration['assignee_ids']),
    ];
    $form['labels'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Labels'),
      '#description' => $this->t('A comma-separated list of GitLab labels.'),
      '#required' => FALSE,
      '#default_value' => implode(', ', $this->configuration['labels']),
    ];
    $form['due_date'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Due date'),
      '#description' => $this->t('A date formatted interpreted by strtotime().'),
      '#required' => FALSE,
      '#default_value' => $this->configuration['due_date'],
    ];
    $form['store_results'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Store the GitLab issue response with the submission'),
      '#description' => $this->t('Store the response JSON and remote URL under the reserved keys %json and %url. Disable to run the remote operation without persisting the response.', [
        '%json' => static::RESERVED_JSON_KEY,
        '%url' => static::RESERVED_URL_KEY,
      ]),
      '#default_value' => $this->configuration['store_results'],
    ];

    $this->elementTokenValidate($form);

    return $this->setSettingsParents($form);
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('project_source') === self::PROJECT_SOURCE_TOKEN) {
      if (trim((string) $form_state->getValue('project_token', '')) === '') {
        $form_state->setErrorByName('project_token', $this->t('Enter the token that selects the GitLab project.'));
      }
      $allowed = array_filter((array) $form_state->getValue('allowed_projects', []));
      if ($allowed === []) {
        $form_state->setErrorByName('allowed_projects', $this->t('Check at least one allowed GitLab project.'));
      }
      // A deleted project can never be used again; require it to be unchecked
      // instead of keeping a reference that a later project could reuse.
      foreach ($allowed as $allowed_id) {
        if (GitlabProject::load((string) $allowed_id) === NULL) {
          $form_state->setErrorByName('allowed_projects', $this->t('The allowed GitLab project %project no longer exists. Uncheck it.', [
            '%project' => $allowed_id,
          ]));
        }
      }
    }
    else {
      $project_id = (string) $form_state->getValue('project_id', '');
      if ($project_id === '') {
        $form_state->setErrorByName('project_id', $this->t('Select the GitLab project.'));
      }
      elseif (GitlabProject::load($project_id) === NULL) {
        $form_state->setErrorByName('project_id', $this->t('The GitLab project %project no longer exists. Select another project.', [
          '%project' => $project_id,
        ]));
      }
    }

    // The reserved keys are part of the handler contract; when result storage
    // is enabled a webform element must not occupy one of them.
    if (!$form_state->getValue('store_results')) {
      return;
    }
    $elements = $this->getWebform()->getElementsInitializedAndFlattened();
    foreach ([static::RESERVED_JSON_KEY, static::RESERVED_URL_KEY] as $key) {
      if (isset($elements[$key])) {
        $form_state->setErrorByName('store_results', $this->t('The reserved result-storage key %key already belongs to a webform element. Rename that element, or disable result storage.', [
          '%key' => $key,
        ]));
        return;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->applyFormStateToConfiguration($form_state);

    // Only the settings of the selected project source are kept, so a stale
    // value of the other source can never take effect.
    if ($this->configuration['project_source'] === self::PROJECT_SOURCE_TOKEN) {
      $this->configuration['project_id'] = '';
      $this->configuration['project_token'] = trim((string) $this->configuration['project_token']);
      $this->configuration['allowed_projects'] = array_values(array_map('strval', array_filter((array) $this->configuration['allowed_projects'])));
    }
    else {
      $this->configuration['project_source'] = self::PROJECT_SOURCE_STATIC;
      $this->configuration['project_token'] = '';
      $this->configuration['allowed_projects'] = [];
    }

    $this->configuration['labels'] = self::parseList((string) $form_state->getValue('labels', ''));
    $this->configuration['assignee_ids'] = self::parseList((string) $form_state->getValue('assignee_ids', ''));
  }

  /**
   * Splits a comma-separated setting into a list of its non-empty values.
   *
   * @param string $value
   *   The comma-separated values.
   *
   * @return string[]
   *   The trimmed values, without empty ones. A "0" is kept.
   */
  private static function parseList(string $value): array {
    return array_values(array_filter(
      array_map('trim', explode(',', $value)),
      static fn (string $item): bool => $item !== '',
    ));
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE): void {
    if (!$update && $webform_submission->getState() === WebformSubmissionInterface::STATE_COMPLETED) {

      $data = $webform_submission->getData();

      // Resolve the GitLab project before anything else. Its server URL and
      // resolved access token select the client, so a project is never
      // silently serviced by another/default server credential.
      $project = $this->resolveProject($webform_submission);
      if ($project === NULL) {
        $this->messenger()->addError($this->t('The GitLab issue could not be created.'));
        return;
      }
      $project_id = $project->getGitLabProjectId();

      $title = $this->replaceTokens($this->configuration['title'], $webform_submission);
      // Values from the submission must not add quick actions, while quick
      // actions written into the description template keep working.
      $description = $this->replaceTokens($this->configuration['description'], $webform_submission, [], [
        'callback' => self::neutralizeTokenValues(...),
      ]);
      if (trim((string) $title) === '' || trim((string) $description) === '') {
        $this->logger->warning('The issue title or description is empty; no issue was created for webform %form submission %submission.', [
          '%form' => $webform_submission->getWebform()->id(),
          '%submission' => $webform_submission->id(),
        ]);
        $this->messenger()->addError($this->t('The GitLab issue could not be created.'));
        return;
      }

      $due_date = NULL;
      if (!empty($this->configuration['due_date'])) {
        $due_date_raw_value = $this->replaceTokens($this->configuration['due_date'], $webform_submission);
        $due_date_value = \strtotime($due_date_raw_value);
        if ($due_date_value === FALSE) {
          $this->logger->warning('Ignored invalid due date provided in webform %form submission %submission.', [
            '%form' => $webform_submission->getWebform()->id(),
            '%submission' => $webform_submission->id(),
          ]);
        }
        else {
          $due_date = DateTimePlus::createFromTimestamp($due_date_value)
            ->getPhpDateTime();
        }
      }

      // Replaces tokens in assignee identifiers ignoring any values that are
      // not integers.
      $assignee_ids = [];
      if (!empty($this->configuration['assignee_ids'])) {
        $assignee_id_values = $this->replaceTokens($this->configuration['assignee_ids'], $webform_submission);
        foreach ($assignee_id_values as $assignee_id_value) {
          if (filter_var($assignee_id_value, \FILTER_VALIDATE_INT)) {
            $assignee_ids[] = (int) $assignee_id_value;
          }
        }
      }

      // Replaces tokens in labels.
      $label_values = $this->replaceTokens($this->configuration['labels'], $webform_submission);
      $labels = array_filter($label_values, fn ($value) => strlen($value) > 0);

      $params = [
        'title' => $title,
        'description' => $description,
        'assignee_ids' => $assignee_ids,
      ];
      if ($due_date !== NULL) {
        $params['due_date'] = $due_date->format('Y-m-d');
      }
      if (count($labels) > 0) {
        $params['labels'] = implode(',', $labels);
      }

      try {
        $client = $this->clientFactory->forProject($project);
        $issue = $client->issues()->create($project_id, $params);
      }
      catch (\Throwable $e) {
        $this->logger->error('Failed to create the GitLab issue for webform %form submission %submission: @message', [
          '%form' => $webform_submission->getWebform()->id(),
          '%submission' => $webform_submission->id(),
          '@message' => $e->getMessage(),
        ]);
        $this->messenger()->addError($this->t('The GitLab issue could not be created. Please try again.'));
        return;
      }

      if (!empty($this->configuration['store_results'])) {
        $data[static::RESERVED_JSON_KEY] = json_encode($issue);
        $data[static::RESERVED_URL_KEY] = $issue['web_url'] ?? '';
        $webform_submission->setData($data);
        $webform_submission->resave();
      }
      $event = new CreateIssueEvent($webform_submission, $issue);
      $this->eventDispatcher->dispatch($event, GitLabEvents::CREATEISSUE);
    }
  }

  /**
   * Resolves the GitLab project an issue is created in for a submission.
   *
   * The project ID comes from the handler configuration or, in token mode,
   * from replacing the project token for the submission. Either way it must
   * be the ID of a configured GitLab project that is operational (the project
   * and its server are enabled) and, in token mode, listed in the allowlist;
   * an empty allowlist allows no project. Anything else, including a numeric
   * GitLab project ID, is rejected and logged.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission.
   *
   * @return \Drupal\gitlab_api\Entity\GitlabProjectInterface|null
   *   The project, or NULL if the resolved value is not allowed.
   */
  protected function resolveProject(WebformSubmissionInterface $webform_submission): ?GitlabProjectInterface {
    $token_mode = $this->configuration['project_source'] === self::PROJECT_SOURCE_TOKEN;
    $project_id = $token_mode
      ? trim((string) $this->replaceTokens($this->configuration['project_token'], $webform_submission))
      : (string) $this->configuration['project_id'];

    // Only a well-formed config entity ID is looked up at all.
    $project = preg_match('/^[a-z0-9_]+$/', $project_id) ? GitlabProject::load($project_id) : NULL;
    if ($project === NULL) {
      $message = 'The GitLab project %project was not found; no issue was created for webform %form submission %submission.';
    }
    elseif (!$project->isOperational()) {
      $message = 'The GitLab project %project or its GitLab server is disabled or missing; no issue was created for webform %form submission %submission.';
    }
    elseif ($token_mode && !in_array($project_id, $this->configuration['allowed_projects'], TRUE)) {
      $message = 'The GitLab project %project is not allowed for this handler; no issue was created for webform %form submission %submission.';
    }
    else {
      return $project;
    }

    // A rejected token value most likely comes from submitted data, a rejected
    // static project from a configuration that needs fixing.
    $this->logger->log($token_mode ? LogLevel::WARNING : LogLevel::ERROR, $message, [
      '%project' => $project_id,
      '%form' => $webform_submission->getWebform()->id(),
      '%submission' => $webform_submission->id(),
    ]);
    return NULL;
  }

  /**
   * Neutralizes GitLab quick actions in the token values of the description.
   *
   * Core's token service calls this with the generated values before it puts
   * them into the description template, so the template's own lines stay
   * unchanged. Each value is treated as if it started a line.
   *
   * Webform applies token suffixes only after this: ":htmldecode" decodes
   * HTML entities, removes NUL characters and filters or strips tags. That
   * can only put a "/" at the start of a line where a line, or the text after
   * an encoded line feed, starts with "/", "&", "<" or NUL here. All of these
   * positions get the leading space; no suffix removes it.
   *
   * @param array $replacements
   *   The token values keyed by token, changed in place.
   */
  private static function neutralizeTokenValues(array &$replacements): void {
    foreach ($replacements as $token => $value) {
      $replacements[$token] = preg_replace(
        '/(?:^\r*|&(?:amp;)*#(?:0*10|[xX]0*[aA]);\r*)\K(?=[\/&<\x00])/m',
        ' ',
        QuickActions::neutralize((string) $value),
      );
    }
  }

  /**
   * Returns an option label that identifies a GitLab project and its server.
   *
   * Contains only the project label, the GitLab project path and the server
   * label, never URLs, tokens or key IDs.
   *
   * @param \Drupal\gitlab_api\Entity\GitlabProjectInterface|string $project
   *   The project or its config entity ID.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The label, marked when the project or its server is disabled or missing.
   */
  protected function projectLabel(GitlabProjectInterface|string $project): TranslatableMarkup {
    if (is_string($project)) {
      $id = $project;
      $project = GitlabProject::load($id);
      if ($project === NULL) {
        return $this->t('@id (missing)', ['@id' => $id]);
      }
    }
    $server = $project->getServer();
    if ($server === NULL) {
      $server_label = $this->t('@id (missing)', ['@id' => $project->getServerId()]);
    }
    else {
      $server_label = $server->label() ?: $server->id();
      if (!$server->status()) {
        $server_label = $this->t('@label (disabled)', ['@label' => $server_label]);
      }
    }
    $label = $this->t('@label (@path) on @server', [
      '@label' => $project->label() ?: $project->id(),
      '@path' => $project->getGitLabProjectPath(),
      '@server' => $server_label,
    ]);
    return $project->status() ? $label : $this->t('@label (disabled)', ['@label' => $label]);
  }

}
