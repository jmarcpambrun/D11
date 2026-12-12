<?php

namespace Drupal\gitlab_api\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\gitlab_api\Entity\GitlabServer;
use Drupal\gitlab_api\Event\CreateProject as CreateProjectEvent;
use Drupal\gitlab_api\GitLabEvents;
use Drupal\gitlab_api\Service\GitLabApiClientFactory;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Webform submission handler to create a new GitLab project.
 *
 * @WebformHandler(
 *   id = "gitlab_api_create_project",
 *   label = @Translation("Create Project"),
 *   category = @Translation("GitLab"),
 *   description = @Translation("Create a new GitLab project."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_UNLIMITED,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 *   tokens = TRUE,
 * )
 */
class CreateProject extends WebformHandlerBase {

  /**
   * Result-storage JSON reserved data key.
   */
  protected const RESERVED_JSON_KEY = 'gitlab_api_project_json';

  /**
   * Result-storage URL reserved data key.
   */
  protected const RESERVED_URL_KEY = 'gitlab_api_project_url';

  /**
   * The GitLab client factory.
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
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): CreateProject {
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
      'server' => '',
      'namespace' => '',
      'path_pattern' => '',
      'name_pattern' => '',
      'store_results' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getSummary() {
    $summary = [];
    $settings = $this->getSettings();

    if ($settings['namespace']) {
      $summary[] = $this->t('Create a project named like %name', [
        '%name' => $settings['name_pattern'],
      ]);

      $summary[] = $this->t('In the %namespace namespace', [
        '%namespace' => $settings['namespace'],
      ]);

      $server_id = (string) $settings['server'];
      $summary[] = $server_id === ''
        ? $this->t('On the default GitLab server')
        : $this->t('On the GitLab server %server', [
          '%server' => $this->serverLabel($server_id),
        ]);

      $summary[] = $this->t('With a path like %path', [
        '%path' => $settings['path_pattern'],
      ]);

      $summary[] = $settings['store_results']
        ? $this->t('Store the project JSON and URL with the submission')
        : $this->t('Do not store the project response');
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
    $server_options = ['' => $this->t('Default server')];
    foreach (GitlabServer::loadEnabledServers() as $id => $server) {
      $server_options[$id] = $server->label() ?: $server->getUrl();
    }
    // A stored server that has since been disabled or deleted stays an option,
    // marked as such. Dropping it would remove the selected value from the
    // list, so saving the handler for any unrelated reason would silently move
    // project creation to another server.
    $current_server_id = (string) $this->configuration['server'];
    if ($current_server_id !== '' && !isset($server_options[$current_server_id])) {
      $server_options[$current_server_id] = $this->serverLabel($current_server_id);
    }
    $form['server'] = [
      '#type' => 'select',
      '#title' => $this->t('GitLab server'),
      '#description' => $this->t('The GitLab server to create the project on. The default server is the one that is enabled and marked as default when the webform is submitted.'),
      '#options' => $server_options,
      '#default_value' => $current_server_id,
    ];
    $form['namespace'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Namespace'),
      '#required' => TRUE,
      '#default_value' => $this->configuration['namespace'],
    ];
    $form['path_pattern'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Project path pattern'),
      '#required' => TRUE,
      '#default_value' => $this->configuration['path_pattern'],
    ];
    $form['name_pattern'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Project name pattern'),
      '#required' => TRUE,
      '#default_value' => $this->configuration['name_pattern'],
    ];
    $form['store_results'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Store the GitLab project response with the submission'),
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
    // A deleted server can never be used again; require another choice instead
    // of storing a reference that fails on every submission.
    $server_id = (string) $form_state->getValue('server', '');
    if ($server_id !== '' && GitlabServer::load($server_id) === NULL) {
      $form_state->setErrorByName('server', $this->t('The GitLab server %server no longer exists. Select another server.', [
        '%server' => $server_id,
      ]));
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
    parent::submitConfigurationForm($form, $form_state);
    $this->applyFormStateToConfiguration($form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE): void {
    if (!$update && $webform_submission->getState() === WebformSubmissionInterface::STATE_COMPLETED) {

      $data = $webform_submission->getData();

      $path = $this->replaceTokens($this->configuration['path_pattern'], $webform_submission);
      $name = $this->replaceTokens($this->configuration['name_pattern'], $webform_submission);
      if (is_array($path) || is_array($name)) {
        $this->logger->error('An invalid path or name was provided in webform %form submission %submission', [
          '%form' => $webform_submission->getWebform()->id(),
          '%submission' => $webform_submission->id(),
        ]);
        return;
      }
      $server_id = (string) $this->configuration['server'];
      try {
        // A client of its own, so that the shared Api service is never
        // redirected to the server selected here.
        $client = $this->clientFactory->forServer($server_id);
        $gitlab_namespace = $client->namespaces()->show($this->configuration['namespace']);
        if (!$gitlab_namespace) {
          throw new \InvalidArgumentException('Invalid namespace');
        }
        $project = $client->projects()->create($name, [
          'namespace_id' => $gitlab_namespace['id'],
          'path' => $path,
        ]);
      }
      catch (\Throwable $e) {
        $this->logger->error('Failed to create the GitLab project on server %server for webform %form submission %submission: @message', [
          '%server' => $server_id !== '' ? $server_id : '(default)',
          '%form' => $webform_submission->getWebform()->id(),
          '%submission' => $webform_submission->id(),
          '@message' => $e->getMessage(),
        ]);
        $this->messenger()->addError($this->t('The GitLab project could not be created. Please try again.'));
        return;
      }
      if (!empty($this->configuration['store_results'])) {
        $data[static::RESERVED_JSON_KEY] = json_encode($project);
        $data[static::RESERVED_URL_KEY] = $project['ssh_url_to_repo'];
        $webform_submission->setData($data);
        $webform_submission->resave();
      }
      $event = new CreateProjectEvent($webform_submission, $project);
      $this->eventDispatcher->dispatch($event, GitLabEvents::CREATEPROJECT);
    }
  }

  /**
   * Returns a human-readable label for a GitLab server ID.
   *
   * @param string $server_id
   *   The GitLab server config entity ID.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The server label, marked when the server is disabled or no longer
   *   exists.
   */
  protected function serverLabel(string $server_id): TranslatableMarkup|string {
    $server = GitlabServer::load($server_id);
    if ($server === NULL) {
      return $this->t('@id (missing)', ['@id' => $server_id]);
    }
    $label = $server->label() ?: $server->getUrl();
    return $server->status() ? $label : $this->t('@label (disabled)', ['@label' => $label]);
  }

}
