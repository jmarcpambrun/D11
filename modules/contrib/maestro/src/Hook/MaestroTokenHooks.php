<?php

namespace Drupal\maestro\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro\Utility\TaskHandler;

/**
 * Token hook implementations for maestro.
 */
class MaestroTokenHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ModuleHandlerInterface $moduleHandler,
    protected RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_token_info().
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $type = [
      'name' => $this->t('Maestro'),
      'description' => $this->t('Tokens for use in Maestro notification messages.'),
      'needs-data' => 'maestro',
    ];

    $maestro = [];

    $maestro['task-url'] = [
      'name' => $this->t('Executable URL'),
      'description' => $this->t('The string URL of the task.'),
    ];

    $maestro['task-id'] = [
      'name' => $this->t('Task Machine Name'),
      'description' => $this->t('The task ID or machine name from the template.'),
    ];

    $maestro['task-name'] = [
      'name' => $this->t('Task Label'),
      'description' => $this->t('The name/label given to the task in the workflow editor.'),
    ];

    $maestro['queueid'] = [
      'name' => $this->t('QueueID'),
      'description' => $this->t('The queueID of the task in question.'),
    ];

    $maestro['queue-token'] = [
      'name' => $this->t('Queue Token'),
      'description' => $this->t('The token assigned to the task in question.'),
    ];

    $maestro['maestro-sitewide-token'] = [
      'name' => $this->t('Maestro Sitewide Token'),
      'description' => $this->t('The key configured as the Maestro Sitewide Token.'),
    ];

    $maestro['template-name'] = [
      'name' => $this->t('Template Name'),
      'description' => $this->t('The name of the template.'),
    ];

    $maestro['assigned-user-names'] = [
      'name' => $this->t('Task assigned usernames'),
      'description' => $this->t('The usernames of the assigned actor(s).'),
    ];

    $maestro['assigned-user-emails'] = [
      'name' => $this->t('Task assigned email address'),
      'description' => $this->t('The email addresses of the assigned actor(s).'),
    ];

    $maestro['assigned-roles'] = [
      'name' => $this->t('Task assigned roles'),
      'description' => $this->t('The roles assigned to this task.'),
    ];

    $maestro['entity-identifier'] = [
      'name' => $this->t('Pull a value out of a field using Maestro Entity Identifier'),
      'description' => $this->t('Use the Entity Identifier to pull a value out of a field.  example: maestro:entity-identifier:uniqueid:field_machine_name.'),
    ];

    $maestro['render-entity-identifier'] = [
      'name' => $this->t('Render an Entity from its Identifier and view mode'),
      'description' => $this->t('Use the Entity Identifier to render an entity based on the view mode.  example: maestro:render-entity-identifier:uniqueid:viewmode.'),
    ];

    $maestro['process-variable-value'] = [
      'name' => $this->t('Process Variable Value'),
      'description' => $this->t('Fetch the value of a process variable.  example: maestro:process-variable-value:process-variable-id.'),
    ];

    return [
      'types' => ['maestro' => $type],
      'tokens' => [
        'maestro' => $maestro,
      ],
    ];
  }

  /**
   * Implements hook_tokens().
   */
  #[Hook('tokens')]
  public function tokens($type, $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];

    if ($type == 'maestro' && !empty($data['maestro'])) {
      $task = $data['maestro']['task'];
      $queueID = $data['maestro']['queueID'];
      $processID = MaestroEngine::getProcessIdFromQueueId($queueID);

      foreach ($tokens as $name => $original) {
        switch ($name) {
          case 'task-url':
            $replacements[$original] = ltrim(TaskHandler::getHandlerURL($queueID), '/');
            break;

          case 'task-id':
            $replacements[$original] = $task['id'];
            break;

          case 'task-name':
            $replacements[$original] = $task['label'];
            break;

          case 'template-name':
            $templateMachineName = MaestroEngine::getTemplateIdFromProcessId($processID);
            $template = MaestroEngine::getTemplate($templateMachineName);
            $replacements[$original] = $template->label;
            break;

          case 'queueid':
            $replacements[$original] = $queueID;
            break;

          case 'queue-token':
            $replacements[$original] = MaestroEngine::getTokenFromQueueId($queueID);
            break;

          case 'maestro-sitewide-token':
            $replacements[$original] = $this->configFactory->get('maestro.settings')->get('maestro_sitewide_token');
            break;

          case 'assigned-user-names':
            $names = [];
            foreach (MaestroEngine::getAssignedNamesOfQueueItem($queueID, TRUE) as $assignee => $arr) {
              if ($arr['assign_type'] == 'user') {
                $names[] = $assignee;
              }
            }
            $replacements[$original] = implode(', ', $names);
            break;

          case 'assigned-user-emails':
            $emails = [];
            $userStorage = $this->entityTypeManager->getStorage('user');
            foreach (MaestroEngine::getAssignedNamesOfQueueItem($queueID, TRUE) as $assignee => $arr) {
              if ($arr['assign_type'] == 'user') {
                $users = $userStorage->loadByProperties(['name' => $assignee]);
                $usr = $users ? reset($users) : FALSE;
                // Skip assignees whose account no longer exists or has no
                // email address, rather than failing the whole replacement.
                if ($usr && $usr->getEmail()) {
                  $emails[] = $usr->getEmail();
                }
              }
            }
            $replacements[$original] = implode(', ', $emails);
            break;

          case 'assigned-roles':
            $roles = [];
            foreach (MaestroEngine::getAssignedNamesOfQueueItem($queueID, TRUE) as $assignee => $arr) {
              if ($arr['assign_type'] == 'role') {
                $roles[] = $assignee;
              }
            }
            $replacements[$original] = implode(', ', $roles);
            break;

          // The multi-part tokens, which carry dynamic parameters:
          // - render-entity-identifier:uniqueid:view_mode renders the entity.
          // - entity-identifier:uniqueid:field_machine_name pulls a field
          //   value from the entity.
          // - process-variable-value:variable_id fetches a process variable.
          // Any other token gets an empty string.
          default:
            $value = $this->dynamicTokenValue($name, $original, $processID, $replacements);
            // For entity-identifier, a value set by a
            // hook_maestro_get_entity_token_value() implementation takes
            // precedence over the built-in one.
            if (!array_key_exists($original, $replacements)) {
            $replacements[$original] = $value;
            }
            break;
        }
      }
    }

    return $replacements;
  }

  /**
   * Resolves the multi-part maestro tokens.
   *
   * @param string $name
   *   The token name, without the type, e.g. entity-identifier:uid:field.
   * @param string $original
   *   The original token text.
   * @param int $processID
   *   The process the token is being replaced for.
   * @param array $replacements
   *   The replacements so far, passed to hook_maestro_get_entity_token_value()
   *   implementations which may add to them.
   *
   * @return mixed
   *   The replacement value, or an empty string.
   */
  protected function dynamicTokenValue(string $name, string $original, $processID, array &$replacements) {
    $replace = '';
    $token_parts = explode(':', $name);
    if (count($token_parts) <= 1) {
      return $replace;
    }
    // We know there's a multi-part token. [0] should be
    // 'render-entity-identifier', 'entity-identifier' or
    // 'process-variable-value'.
    if ($token_parts[0] == 'render-entity-identifier') {
      // Format is maestro:render-entity-identifier:uniqueid:view_mode.
      if (count($token_parts) == 3) {
        $uniqueIdentifier = MaestroEngine::getEntityIdentiferFieldsByUniqueID($processID, $token_parts[1]);
        $entity_id = $uniqueIdentifier[$token_parts[1]]['entity_id'] ?? NULL;
        $entity_type = $uniqueIdentifier[$token_parts[1]]['entity_type'] ?? NULL;
        $view_mode = $token_parts[2] ?? 'full';
        if ($entity_id && $entity_type) {
          $entity = $this->entityTypeManager->getStorage($entity_type)->load($entity_id);
          if ($entity instanceof EntityInterface) {
            $render_array = $this->entityTypeManager
              ->getViewBuilder($entity_type)
              ->view($entity, $view_mode);
            // renderInIsolation() brings its own render context, so this also
            // works when the orchestrator runs under drush or cron, where
            // render() throws "Render context is empty".
            $replace = $this->renderer->renderInIsolation($render_array);
          }
        }
      }
    }
    elseif ($token_parts[0] == 'entity-identifier') {
      // Format is maestro:entity-identifier:uniqueid:field_machine_name.
      // Part [1] will be the unique ID and [2] will be the field to pull the
      // value out of the entity.
      if (count($token_parts) == 3) {
        $uniqueIdentifier = MaestroEngine::getEntityIdentiferFieldsByUniqueID($processID, $token_parts[1]);
        $entity_type = $uniqueIdentifier[$token_parts[1]]['entity_type'] ?? NULL;
        if ($entity_type) {
          $entity = $this->entityTypeManager->getStorage($entity_type)->load($uniqueIdentifier[$token_parts[1]]['entity_id']);
          if ($entity) {
            // We support 2 different types of entities out of the box here:
            // content types and webforms. Other entity types can be handled by
            // hook_maestro_get_entity_token_value().
            switch ($entity->getEntityTypeId()) {
              case 'webform_submission':
                if ($this->moduleHandler->moduleExists('maestro_webform')) {
                  /** @var \Drupal\webform\WebformSubmissionInterface $entity */
                  $replace = $entity->getElementData($token_parts[2]);
                }
                break;

              case 'node':
                $replace = $entity->{$token_parts[2]}->getValue();
                if (is_array($replace)) {
                  // Bail out once we know we have a value.
                  $replace = current($replace)['value'];
                }
                break;
            }
            // Let's pass off the fetching of the data to any hooks that wish
            // to do any work on the entity type.
            $this->moduleHandler->invokeAll('maestro_get_entity_token_value', [
              $entity, $name, $original, $token_parts, &$replacements,
            ]);
          }
        }
      }
    }
    elseif ($token_parts[0] == 'process-variable-value') {
      // Part [1] will be the process variable ID.
      $pv = MaestroEngine::getProcessVariable($token_parts[1], $processID);
      if ($pv !== FALSE) {
        $replace = $pv;
      }
    }
    return $replace;
  }

}
