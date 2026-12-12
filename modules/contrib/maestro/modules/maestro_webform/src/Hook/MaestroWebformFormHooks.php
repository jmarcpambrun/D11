<?php

namespace Drupal\maestro_webform\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro_webform\Plugin\EngineTasks\MaestroWebformTask;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Form hook implementations for maestro_webform.
 */
class MaestroWebformFormHooks {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $config = $this->configFactory->get('maestro.settings');
    $query = $this->requestStack->getCurrentRequest()->query;
    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));
    $tokenValue = '';
    $tokenQueueID = FALSE;
    $taskStatus = NULL;
    $processStatus = NULL;
    $this_task = NULL;
    // If we are using a sitewide token in our task URL, try to detect it.
    $sitewideToken = $config->get('maestro_sitewide_token');
    if ($sitewideToken != '') {
      // See if the token exists in the URL.
      $tokenValue = $query->get($sitewideToken, '');
      $tokenValue = Html::escape($tokenValue);
      if ($tokenValue != '') {
        $tokenQueueID = MaestroEngine::getQueueIdFromToken($tokenValue);
        $queueRecord = NULL;
        if ($tokenQueueID) {
          $queueRecord = MaestroEngine::getQueueEntryById($tokenQueueID);
        }
        if ($queueRecord) {
          $processRecord = MaestroEngine::getProcessEntryById($queueRecord->process_id->getString());
          if ($processRecord) {
            $taskStatus = intval($queueRecord->status->getString());
            $processStatus = intval($processRecord->complete->getString());
          }
        }
        // This should be a valid token on an open task.
        if ($tokenQueueID !== FALSE && $taskStatus === 0 && $processStatus === 0) {
          // Since we have a token, we can transpose those values to our
          // QueueID variable.
          $queueID = $tokenQueueID;
          $isMaestro = 1;
        }
        else {
          // Just to be sure, deny access if someone is trying to reuse this
          // token.
          throw new AccessDeniedHttpException();
        }
      }
    }

    // Both these keys need to exist populated by the Query String or token.
    if ($isMaestro && $queueID) {
      // Just because we have some of the right values, we will check if this
      // is even a valid task.
      $queueRecord = MaestroEngine::getQueueEntryById($queueID);
      if ($queueRecord) {
        $processRecord = MaestroEngine::getProcessEntryById($queueRecord->process_id->getString());
        if ($processRecord) {
          $taskStatus = intval($queueRecord->status->getString());
          $processStatus = intval($processRecord->complete->getString());
        }
      }
      if ($taskStatus !== 0 || $processStatus !== 0 || !MaestroEngine::canUserExecuteTask($queueID, $this->currentUser->id())) {
        // Redirect to access denied.
        throw new AccessDeniedHttpException();
      }

      $templateTask = MaestroEngine::getTemplateTaskByQueueID($queueID);
      // We only care about Maestro Webform tasks.
      // We check this by determining if the current task is the
      // MaestroWebformTask or any inherited version.
      if ($templateTask) {
        $this_task = MaestroEngine::getPluginTask($templateTask['tasktype']);
      }
      if ($templateTask && $this_task instanceof MaestroWebformTask) {
        $storage = $form_state->getStorage();
        if ($storage && array_key_exists('form_display', $storage)) {
          $thisForm = $storage['form_display']->get('bundle');
          $targetEntityType = $storage['form_display']->get('targetEntityType');
          if ($isMaestro == 1 &&
              $targetEntityType == 'webform_submission' &&
              $templateTask['data']['webform_machine_name'] == $thisForm) {
            // We now know this is a webform submission. We are going to add in
            // our own form fields here.
            $form['maestro'] = [
              '#tree' => TRUE,
            ];

            $form['maestro']['type'] = [
              '#type' => 'hidden',
              '#default_value' => $thisForm,
              '#required' => TRUE,
            ];

            $form['maestro']['queue_id'] = [
              '#type' => 'hidden',
              '#default_value' => $queueID,
              '#required' => TRUE,
            ];

            $form['maestro']['process_id'] = [
              '#type' => 'hidden',
              '#default_value' => MaestroEngine::getProcessIdFromQueueId($queueID),
              '#required' => TRUE,
            ];

            if ($tokenValue != '' && $sitewideToken != '') {
              $form['maestro'][$sitewideToken] = [
                '#type' => 'hidden',
                '#default_value' => $tokenValue,
                '#required' => TRUE,
              ];
            }

            $form['actions']['submit']['#submit'][] = 'maestro_webform_webform_type_task_submit';
          }
        }
      }
    }
  }

}
