<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\gitlab_api\Entity\GitlabProject;
use Drupal\gitlab_api\Entity\GitlabServer;
use Drupal\key\Entity\Key;

/**
 * Add/edit form for GitLab Project.
 */
final class GitlabProjectForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\gitlab_api\Entity\GitlabProjectInterface $entity */
    $entity = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $entity->label(),
      '#required' => TRUE,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $entity->id(),
      '#machine_name' => [
        'exists' => '\\Drupal\\gitlab_api\\Entity\\GitlabProject::load',
      ],
      '#disabled' => !$entity->isNew(),
      '#description' => $this->t('Used in webhook URL: /gitlab-api/webhook/{this}.'),
    ];

    $server_options = [];
    foreach (GitlabServer::loadEnabledServers() as $id => $server) {
      $server_options[$id] = $server->label() ?: $server->getUrl();
    }
    // A project that already points at a server which has since been disabled
    // keeps that server as an option. Dropping it would remove the currently
    // selected value from the list, so saving the form for any unrelated
    // reason would silently move the project to another server.
    $current_server_id = $entity->getServerId();
    if ($current_server_id !== '' && !isset($server_options[$current_server_id])) {
      $current_server = GitlabServer::load($current_server_id);
      if ($current_server !== NULL) {
        $server_options[$current_server_id] = $this->t('@label (disabled)', [
          '@label' => $current_server->label() ?: $current_server->getUrl(),
        ]);
      }
    }
    $form['server'] = [
      '#type' => 'select',
      '#title' => $this->t('GitLab Server'),
      '#options' => $server_options,
      '#default_value' => $entity->getServerId(),
      '#required' => TRUE,
      '#empty_option' => $this->t('- Select -'),
    ];
    $form['gitlab_project_id'] = [
      '#type' => 'number',
      '#title' => $this->t('GitLab numeric project ID'),
      '#default_value' => $entity->getGitLabProjectId() ?: NULL,
      '#required' => TRUE,
      '#min' => 1,
    ];
    $form['gitlab_project_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('GitLab project path'),
      '#description' => $this->t('e.g. mygroup/myproject'),
      '#default_value' => $entity->getGitLabProjectPath(),
      '#required' => TRUE,
    ];

    $key_options = [];
    foreach (Key::loadMultiple() as $id => $key) {
      $key_options[$id] = $key->label();
    }

    $form['access_token_source'] = [
      '#type' => 'radios',
      '#title' => $this->t('Access token source'),
      '#options' => [
        GitlabProject::TOKEN_SOURCE_SERVER => $this->t("Inherit from the server's authentication token"),
        GitlabProject::TOKEN_SOURCE_KEY => $this->t('Use a Key entity (per-project override)'),
      ],
      '#default_value' => $entity->getAccessTokenSource(),
      '#required' => TRUE,
    ];
    $form['access_token_key'] = [
      '#type' => 'select',
      '#title' => $this->t('Access token (Key entity)'),
      '#options' => $key_options,
      '#default_value' => $entity->getAccessTokenKeyId(),
      '#empty_option' => $this->t('- Select -'),
      '#description' => $this->t('A GitLab Personal or Project Access Token, stored in a Key entity.'),
      '#states' => [
        'visible' => [
          ':input[name="access_token_source"]' => ['value' => GitlabProject::TOKEN_SOURCE_KEY],
        ],
        'required' => [
          ':input[name="access_token_source"]' => ['value' => GitlabProject::TOKEN_SOURCE_KEY],
        ],
      ],
    ];

    $form['webhook_secret_keys'] = [
      '#type' => 'select',
      '#title' => $this->t('Webhook secret(s) (Key entities)'),
      '#options' => $key_options,
      '#multiple' => TRUE,
      '#default_value' => $entity->getWebhookSecretKeyIds(),
      '#description' => $this->t('Any selected secret will pass verification on inbound webhooks. Use multiple to support rotation. Not needed when a signature is required.'),
      '#states' => [
        'required' => [
          ':input[name="require_webhook_signature"]' => ['checked' => FALSE],
        ],
      ],
    ];
    $form['webhook_signing_keys'] = [
      '#type' => 'select',
      '#title' => $this->t('Webhook signing tokens (Key entities)'),
      '#options' => $key_options,
      '#multiple' => TRUE,
      '#default_value' => $entity->getWebhookSigningKeyIds(),
      '#description' => $this->t('The signing token GitLab shows for the webhook, starting with whsec_. A signed webhook must match one of the selected tokens and its secret token is then ignored. Use multiple to support rotation.'),
    ];
    $form['require_webhook_signature'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Require a signature'),
      '#default_value' => $entity->isWebhookSignatureRequired(),
      '#description' => $this->t('Reject webhooks without a valid signature, even when their secret token is correct.'),
    ];
    $form['maintainers'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Maintainer usernames'),
      '#description' => $this->t('Comma-separated GitLab usernames, no @. Exposed in ECA actions as @-mentions. The ECA slash command condition only accepts commands from these users unless its "Only project maintainers" option is off.'),
      '#default_value' => implode(', ', $entity->getMaintainers()),
    ];
    $form['dispatch_confidential_events'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Dispatch confidential issue and comment events'),
      '#description' => $this->t('GitLab sends separate events for confidential issues, for comments on them and for internal comments on any issue or merge request. When checked, they trigger the same ECA events as regular issues and comments, with the token [event:confidential] set to TRUE. ECA models may then forward confidential content outside GitLab, for example to email, chat or AI services. Only check this when every model reacting to these events handles confidential content appropriately.'),
      '#default_value' => $entity->dispatchesConfidentialEvents(),
    ];
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $entity->status(),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $source = (string) $form_state->getValue('access_token_source');
    if ($source === GitlabProject::TOKEN_SOURCE_KEY && (string) $form_state->getValue('access_token_key') === '') {
      $form_state->setErrorByName('access_token_key', $this->t('Select a Key entity, or switch the source to inherit from the server.'));
    }

    // A required signature makes the webhook secrets unused, so they are only
    // mandatory without it.
    if ($form_state->getValue('require_webhook_signature')) {
      if (array_filter((array) $form_state->getValue('webhook_signing_keys')) === []) {
        $form_state->setErrorByName('webhook_signing_keys', $this->t('Select at least one signing token, or do not require a signature.'));
      }
    }
    elseif (array_filter((array) $form_state->getValue('webhook_secret_keys')) === []) {
      $form_state->setErrorByName('webhook_secret_keys', $this->t('Select at least one webhook secret, or require a signature.'));
    }

    // A numeric project ID is unique per GitLab instance only, so it must be
    // unique per server, not across all GitLab Project entities.
    $server_id = (string) $form_state->getValue('server');
    /** @var \Drupal\gitlab_api\Entity\GitlabProjectInterface[] $duplicates */
    $duplicates = $this->entityTypeManager->getStorage('gitlab_project')->loadByProperties([
      'server' => $server_id,
      'gitlab_project_id' => (int) $form_state->getValue('gitlab_project_id'),
    ]);
    foreach ($duplicates as $other) {
      if ($other->id() !== $form_state->getValue('id')) {
        $server = GitlabServer::load($server_id);
        $form_state->setErrorByName('gitlab_project_id', $this->t('Another GitLab Project (%label) already uses this GitLab project ID on server %server.', [
          '%label' => $other->label(),
          '%server' => $server?->label() ?: $server_id,
        ]));
        break;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    assert($entity instanceof GitlabProject);
    $values = $form_state->getValues();

    $maintainers = (string) ($values['maintainers'] ?? '');
    $values['maintainers'] = array_values(array_filter(array_map('trim', explode(',', $maintainers))));

    $values['dispatch_confidential_events'] = (bool) ($values['dispatch_confidential_events'] ?? FALSE);

    if (($values['access_token_source'] ?? '') === GitlabProject::TOKEN_SOURCE_SERVER) {
      $values['access_token_key'] = '';
    }

    foreach ($values as $key => $value) {
      $entity->set($key, $value);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved GitLab Project %label.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

}
