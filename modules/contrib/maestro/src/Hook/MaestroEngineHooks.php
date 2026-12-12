<?php

namespace Drupal\maestro\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;

/**
 * Maestro's own implementations of the hooks the Maestro engine invokes.
 */
class MaestroEngineHooks {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_maestro_post_production_assignments().
   */
  #[Hook('maestro_post_production_assignments')]
  public function maestroPostProductionAssignments($templateMachineName, $taskID, $queueID): void {
    // For our Maestro implementation, we are concerned only with the content
    // type task. We need to detect if there is an already existing task that
    // has created a piece of content that matches the unique_id and content
    // type. If so, we alter the handler from the default handler the task
    // template provided to a handler that allows the console to edit the
    // existing content and still tack on the appropriate maestro hooks.
    $task = MaestroEngine::getTemplateTaskByID($templateMachineName, $taskID);
    if ($task['tasktype'] == 'MaestroContentType') {
      // Let's see if this process has any variables that align to the
      // template task's uniqueID requirements for the content type task.
      $processID = MaestroEngine::getProcessIdFromQueueId($queueID);
      $uniqueIdentifier = $task['data']['unique_id'];

      $entityIdentifier = MaestroEngine::getEntityIdentiferByUniqueID($processID, $uniqueIdentifier);
      if ($entityIdentifier) {
        // We have a match. Adjust the queue item's handler to suit.
        $queueRecord = $this->entityTypeManager->getStorage('maestro_queue')->load($queueID);
        if (isset($task['data']['link_to_edit']) && $task['data']['link_to_edit'] == 1) {
          // Stored relative to the site, not with $base_url: when the
          // orchestrator runs under drush or cron, $base_url is not the site's
          // address (e.g. http://default). The task console links it
          // correctly.
          $queueRecord->set('handler', '/node/' . intval($entityIdentifier) . '/edit?maestro=1&queueid=' . $queueID);
        }
        else {
          $queueRecord->set('handler', '/node/' . intval($entityIdentifier) . '?maestro=1');
        }

        $queueRecord->save();
      }
    }
  }

  /**
   * Implements hook_maestro_task_console_interactive_url_alter().
   */
  #[Hook('maestro_task_console_interactive_url_alter')]
  public function maestroTaskConsoleInteractiveUrlAlter(&$handler, &$query_options, $taskTemplate, $queueRecord, $templateMachineName, $url_type): void {
    // Detect if we are using the site-wide token and replace, if necessary,
    // the query option for our placeholder to the site-wide token.
    if ($url_type == 'internal') {
      $sitewideToken = $this->configFactory->get('maestro.settings')->get('maestro_sitewide_token');
      if ($sitewideToken != '' && array_key_exists('queueid_or_token', $query_options)) {
        // Replace the 'queueid_or_token' key with our site-wide token if it
        // exists.
        $query_options[$sitewideToken] = $query_options['queueid_or_token'];
        unset($query_options['queueid_or_token']);
      }
      else {
        $query_options['queueid'] = $query_options['queueid_or_token'];
        unset($query_options['queueid_or_token']);
      }
    }
  }

  /**
   * Implements hook_maestro_template_validation_check().
   */
  #[Hook('maestro_template_validation_check')]
  public function maestroTemplateValidationCheck($templateMachineName, &$validation_failure_tasks, &$validation_information_tasks): void {
    // For our purposes, we will check to see if the template has any tasks
    // that are set to have status turned on even though we have the number of
    // status stages set to 0. Also check for tasks with a status number of 0.
    $notice = [];
    $taskStatusIsSet = FALSE;
    $templateStatusIsOn = FALSE;
    $template = MaestroEngine::getTemplate($templateMachineName);

    if (isset($template->default_workflow_timeline_stage_count) && $template->default_workflow_timeline_stage_count > 0) {
      $templateStatusIsOn = TRUE;
    }
    foreach ($template->tasks as $task) {
      if (isset($task['participate_in_workflow_status_stage']) && $task['participate_in_workflow_status_stage'] == TRUE) {
        $taskStatusIsSet = TRUE;
        if (isset($task['workflow_status_stage_number']) && $task['workflow_status_stage_number'] == 0) {
          $validation_information_tasks[] = [
            'taskID' => $task['id'],
            'taskLabel' => $task['label'],
            'reason' => $this->t('The task is set to participate in the setting of status messages, however,
              the task has 0 set for the task stage.  This will not set any status stage message.'),
          ];
        }
      }
    }
    if (!$templateStatusIsOn && $taskStatusIsSet) {
      // Make our template warning first.
      $notice[] = [
        'taskID' => $this->t('Entire Template'),
        'taskLabel' => $this->t('Entire Template'),
        'reason' => $this->t('The template has the "The default number of stages you wish to show this workflow having" option set to 0,
          however, there are tasks that set status. This will cause no status to show for newly spawned processes of this template.'),
      ];
      $validation_information_tasks = array_merge($notice, $validation_information_tasks);
    }
  }

}
