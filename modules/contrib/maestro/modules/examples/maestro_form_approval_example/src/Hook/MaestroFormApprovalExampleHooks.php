<?php

namespace Drupal\maestro_form_approval_example\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\maestro\Engine\MaestroEngine;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for maestro_form_approval_example.
 *
 * The interactive and batch handler functions stay procedural in
 * maestro_form_approval_example.module: the template stores and calls them
 * by name.
 */
class MaestroFormApprovalExampleHooks {

  use StringTranslationTrait;

  public function __construct(
    protected RequestStack $requestStack,
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_maestro_interactive_handlers().
   *
   * Returns an array of function names and help text that will be displayed
   * in the edit task form under the handler field.
   */
  #[Hook('maestro_interactive_handlers')]
  public function maestroInteractiveHandlers(): array {
    return [
      'maestro_form_approval_example_manager_approval_form' => $this->t('Review Request (identifier: request) - provides an Accept and Reject action buttons.'),
    ];
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    // Just a quick and easy way to override the submit button for our example.
    // For regular users, don't give them the option to unpublish etc.
    // As per the note in maestro.module, this IF statement should also test to
    // see if the content type we're editing is attached to a process,
    // regardless if the maestro and queueid keys exist in the URL.
    // For the purposes of this demo, testing to see if the query string has the
    // 2 keys we need is sufficient.
    $storage = $form_state->getStorage();
    if (array_key_exists('form_display', $storage)) {
      $thisForm = $storage['form_display']->get('bundle');
    }
    else {
      $thisForm = NULL;
    }
    $query = $this->requestStack->getCurrentRequest()->query;
    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));
    // Both these keys need to exist.
    if ($isMaestro > 0 && $queueID > 0) {
      $templateTask = MaestroEngine::getTemplateTaskByQueueID($queueID);
      if ($templateTask
        && $templateTask['tasktype'] == 'MaestroContentType'
        && MaestroEngine::canUserExecuteTask($queueID, $this->currentUser->id())
        && $templateTask['data']['content_type'] == $thisForm
      ) {
        $form['actions']['submit']['#value'] = $this->t('Submit Request');
        $form['actions']['publish']['#value'] = $this->t('Submit Request');
        $form['actions']['unpublish']['#value'] = $this->t('Submit Request');
      }
    }
  }

  /**
   * Implements hook_maestro_task_console_interactive_link_alter().
   */
  #[Hook('maestro_task_console_interactive_link_alter')]
  public function maestroTaskConsoleInteractiveLinkAlter(&$link, array $templateTask, $queueRecord, $templateMachineName): void {
    /*
     * We have the link, the task detail record, queue record and the
     * templateName available to us to alter the link.
     * First, we should check if this is the workflow or template that we want
     * to change the active task action for, else we will affect all tasks.
     */
    if ($templateMachineName == 'form_approval_flow') {
      $processID = $queueRecord->process_id->getString();
      $processVariable = MaestroEngine::getProcessVariable('rejected', $processID);
      if ($processVariable == '0' && $templateTask['id'] == 'submit_request') {
        // The task is our submit request AND we have a process variable set
        // means it was either saved and not completed or rejected by the
        // manager.
        $link = 'Create your request';
      }
      elseif ($processVariable == '1' && $templateTask['id'] == 'submit_request') {
        // First time through.
        $link = 'Your request was rejected. Please edit and resubmit';
      }

      // The second task we have for a manager is the approval task. We can
      // alter that link text too.
      if ($templateTask['id'] == 'manager_approval') {
        $link = 'Manager Approval';
      }
    }
  }

  /**
   * Implements hook_maestro_task_console_alter_execution_link().
   */
  #[Hook('maestro_task_console_alter_execution_link')]
  public function maestroTaskConsoleAlterExecutionLink(&$existing_execution_form_elements, $templateTask, $queueRecord, $templateMachineName): void {
    /*
     * Example of how you can add your own custom links in the
     * actions/operations task console or alter the action form completely for
     * this task. It's a drupal form and you are passed in $form as rendered by
     * the taskconsole for this task.
     *
     * By default, the drupal console will use the FORM API Element type
     * 'operations' which is a special use-case of the dropbutton element that
     * can have multiple links or actions that appear as part of the button.
     * https://api.drupal.org/api/drupal/core%21lib%21Drupal%21Core%21Render%21Element%21Dropbutton.php/class/Dropbutton/8.2.x
     *
     * For this specific example use: There's already a link to view the report
     * in the approval form. We will show how to provide it as an extra action
     * to the dropButton links.
     *
     * If one did not want to use the dropButton 'operations' element, then you
     * fully alter it here and change the way the actions appear in the task
     * console.
     */

    /*
     * We're simply picking off the entity in our process variable.
     * See the maestro_form_approval_example_manager_approval_form function for
     * more explanation.
     *
     * First, we should check if this is the workflow or template that we want
     * to change the active task action for, else we will affect all tasks.
     */
    if ($templateMachineName == 'form_approval_flow' && $templateTask['id'] == 'manager_approval') {
      $processID = $queueRecord->process_id->getString();
      $entityID = MaestroEngine::getEntityIdentiferByUniqueID($processID, 'request');
      $url = Url::fromUserInput('/node/' . $entityID, ['attributes' => ['target' => '_new']]);

      // We are appending our link to data element['#links'].
      $existing_execution_form_elements['data']['#links']['custom_link'] = [
        'title' => $this->t('View Request in separate page'),
        'url' => $url,
      ];
    }
  }

}
