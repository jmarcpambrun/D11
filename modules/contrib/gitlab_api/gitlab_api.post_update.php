<?php

/**
 * @file
 * Post-update hooks for gitlab_api.
 */

declare(strict_types=1);

use Drupal\gitlab_api\Entity\GitlabProject;
use Drupal\gitlab_api\Entity\GitlabServer;

/**
 * Backfill GitlabServer.label from the URL when missing.
 *
 * Earlier revisions used `url` as the entity label. This change makes `label`
 * a real, separately-stored field; copy the URL into label for any server
 * that has none.
 */
function gitlab_api_post_update_backfill_server_label(): void {
  /** @var \Drupal\gitlab_api\Entity\GitlabServer $server */
  foreach (GitlabServer::loadMultiple() as $server) {
    if ((string) $server->label() === '') {
      $server->set('label', $server->getUrl());
      $server->save();
    }
  }
}

/**
 * Backfill GitlabServer.status on servers stored before the flag existed.
 *
 * The enabled/disabled flag arrived with the server status feature. Config
 * objects written by earlier releases carry no `status` key at all, because
 * back then it was neither an entity key nor part of `config_export`.
 *
 * That matters because the queries behind ::loadDefaultServer() and
 * ::loadEnabledServers() filter on `status` and are resolved against the raw
 * stored config data, not against the ConfigEntityBase PHP default. A server
 * without the key never matches, so an otherwise healthy site would lose its
 * default server until every server is re-saved by hand.
 *
 * The raw config objects are edited on purpose: loading the entity would
 * apply the TRUE default and paper over the very gap this hook closes. Only
 * a missing key is filled in, so a server that was deliberately disabled
 * stays disabled and the hook is safe to re-run.
 *
 * @todo Remove this hook once all known sites have run it.
 *   Target: gitlab_api 4.x.
 */
function gitlab_api_post_update_backfill_server_status(): void {
  $configFactory = \Drupal::configFactory();
  foreach ($configFactory->listAll('gitlab_api.gitlab_server.') as $configName) {
    $config = $configFactory->getEditable($configName);
    if (!array_key_exists('status', $config->getRawData())) {
      $config->set('status', TRUE)->save();
    }
  }
}

/**
 * Repair GitlabServer.default_server values stored as NULL.
 *
 * Before the property had a default, a server created without the flag (any
 * way other than the admin form: the entity API, a recipe or a config import)
 * was written with `default_server: null`. Config schema casting keeps NULL
 * as NULL, and on the next load that NULL cannot be assigned to the typed
 * property, so every load of that server failed with a TypeError, including
 * ::loadDefaultServer() and ::loadEnabledServers().
 *
 * The raw config objects are edited on purpose, because loading the entity is
 * exactly what fails. Only a NULL value is replaced, with FALSE, so the hook
 * is safe to re-run.
 *
 * @todo Remove this hook once all known sites have run it.
 *   Target: gitlab_api 4.x.
 */
function gitlab_api_post_update_repair_null_default_server(): void {
  $configFactory = \Drupal::configFactory();
  foreach ($configFactory->listAll('gitlab_api.gitlab_server.') as $configName) {
    $config = $configFactory->getEditable($configName);
    $data = $config->getRawData();
    if (array_key_exists('default_server', $data) && $data['default_server'] === NULL) {
      $config->set('default_server', FALSE)->save();
    }
  }
}

/**
 * Remove the 2.x result element settings of Create Project webform handlers.
 *
 * In 2.3.x and 3.0.0-alpha1 the handler wrote the project JSON and the SSH
 * clone URL into the webform elements named by its `field_gitlab_project` and
 * `field_gitlab_url` settings. 3.0 stores both under the fixed submission data
 * keys `gitlab_api_project_json` and `gitlab_api_project_url` instead. The old
 * settings are no longer read, and the config schema no longer describes them.
 * The elements they named are no longer filled, so the returned message lists
 * every handler that named one, for the site builder to follow up as described
 * in UPGRADE.txt.
 *
 * The raw webform config objects are edited on purpose. Saving the webform
 * entity would not drop the keys: the handler plugin keeps every stored
 * setting, known or not, and would also write its current defaults into each
 * handler. Raw config also needs neither the webform module nor the handler
 * plugin, so a site without webform simply has nothing to clean. Only the two
 * keys are removed, only from Create Project handlers, and only configs that
 * carry them are saved, so the hook is safe to re-run.
 *
 * @todo Remove this hook once all known sites have run it.
 *   Target: gitlab_api 4.x.
 */
function gitlab_api_post_update_remove_create_project_result_elements(): string {
  $configFactory = \Drupal::configFactory();
  $cleaned = 0;
  $affected = [];
  foreach ($configFactory->listAll('webform.webform.') as $configName) {
    $config = $configFactory->getEditable($configName);
    $changed = FALSE;
    foreach ($config->getRawData()['handlers'] ?? [] as $handlerId => $handler) {
      if (($handler['id'] ?? NULL) !== 'gitlab_api_create_project') {
        continue;
      }
      $elements = [];
      $found = FALSE;
      foreach (['field_gitlab_project', 'field_gitlab_url'] as $key) {
        if (!array_key_exists($key, $handler['settings'] ?? [])) {
          continue;
        }
        $found = TRUE;
        if ((string) $handler['settings'][$key] !== '') {
          $elements[] = (string) $handler['settings'][$key];
        }
        $config->clear('handlers.' . $handlerId . '.settings.' . $key);
      }
      if (!$found) {
        continue;
      }
      $changed = TRUE;
      $cleaned++;
      if ($elements) {
        $affected[] = t('webform @webform, handler @handler: @elements', [
          '@webform' => substr($configName, strlen('webform.webform.')),
          '@handler' => $handlerId,
          '@elements' => implode(', ', $elements),
        ]);
      }
    }
    if ($changed) {
      $config->save();
    }
  }

  if ($cleaned === 0) {
    return (string) t('No Create Project webform handler carried the removed result element settings.');
  }
  $message = (string) \Drupal::translation()->formatPlural(
    $cleaned,
    'Removed the obsolete result element settings from 1 Create Project webform handler.',
    'Removed the obsolete result element settings from @count Create Project webform handlers.',
  );
  if ($affected) {
    $message .= ' ' . t('The following handlers no longer fill the webform elements they were configured for: @list. With result storage enabled (the default), the project JSON and the SSH clone URL are stored under the submission data keys gitlab_api_project_json and gitlab_api_project_url instead. See "Create Project webform handler" in UPGRADE.txt.', [
      '@list' => implode('; ', $affected),
    ]);
  }
  return $message;
}

/**
 * Store webhook secrets and Create Issue assignees and labels as plain lists.
 *
 * The multi-select of the GitLab project form stored the webhook secret Key
 * IDs as a map keyed by Key ID. Projects are re-saved, which stores them as a
 * list.
 *
 * The Create Issue webform handler stored an empty assignee or label setting
 * as a list holding one empty string, and kept empty values between commas.
 * Those empty values are removed. As in
 * gitlab_api_post_update_remove_create_project_result_elements(), the raw
 * webform config objects are edited on purpose, so a site without webform
 * simply has nothing to clean.
 *
 * Only changed configs are saved, so the hook is safe to re-run.
 *
 * @todo Remove this hook once all known sites have run it.
 *   Target: gitlab_api 4.x.
 */
function gitlab_api_post_update_store_plain_lists(): void {
  foreach (GitlabProject::loadMultiple() as $project) {
    if (!array_is_list($project->getWebhookSecretKeyIds())) {
      $project->save();
    }
  }

  $configFactory = \Drupal::configFactory();
  foreach ($configFactory->listAll('webform.webform.') as $configName) {
    $config = $configFactory->getEditable($configName);
    $changed = FALSE;
    foreach ($config->getRawData()['handlers'] ?? [] as $handlerId => $handler) {
      if (($handler['id'] ?? NULL) !== 'gitlab_api_create_issue') {
        continue;
      }
      foreach (['assignee_ids', 'labels'] as $key) {
        $values = $handler['settings'][$key] ?? NULL;
        if (!is_array($values)) {
          continue;
        }
        $list = array_values(array_filter(
          array_map(static fn ($value): string => trim((string) $value), $values),
          static fn (string $value): bool => $value !== '',
        ));
        if ($list !== $values) {
          $config->set('handlers.' . $handlerId . '.settings.' . $key, $list);
          $changed = TRUE;
        }
      }
    }
    if ($changed) {
      $config->save();
    }
  }
}
