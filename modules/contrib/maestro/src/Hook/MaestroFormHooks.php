<?php

namespace Drupal\maestro\Hook;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Form hook implementations for maestro.
 *
 * The content type task submit handlers added here stay procedural in
 * maestro.module: forms store them by name.
 */
class MaestroFormHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
    protected AccountProxyInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'plugin.manager.set_process_variable_plugins')]
    protected PluginManagerInterface $spvPluginManager,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for template_edit_task.
   */
  #[Hook('form_template_edit_task_alter')]
  public function formTemplateEditTaskAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $triggering_element = $form_state->getTriggeringElement();
    if (isset($triggering_element)) {
      // For set process variable tasks, we have the ability to add plugins
      // that perform SPV functions with a handy UI. The outer wrapper is
      // "spv[plugin_wrapper]" that all SPV Plugins use. IF that's changed, we
      // offload to the appropriate plugin to get the innards of the config.
      if (strstr($triggering_element['#name'], 'spv[plugin_wrapper]') !== FALSE) {
        $spv_plugin_option = $form_state->getValue(['spv', 'spv_plugin']);
        $templateMachineName = $form_state->getValue('template_machine_name');
        $task_id = $form_state->getValue('task_id');
        if ($spv_plugin_option && $templateMachineName && $task_id) {
          // Fire up the plugin and let it create the config form elements.
          $task = MaestroEngine::getTemplateTaskByID($templateMachineName, $task_id);
          $spv_plugin = $this->spvPluginManager->createInstance(
            $spv_plugin_option,
            [
              'form' => $form,
              'form_state' => $form_state,
              'templateMachineName' => $templateMachineName,
              'task' => $task,
            ]
          );
          $form_elements = $spv_plugin->getSPVTaskConfigFormElements();
          $form['spv']['plugin_wrapper'] = [
            '#type' => 'fieldset',
            '#prefix' => '<div id="spv-plugin-ajax-refresh-wrapper"',
            '#suffix' => '</div>',
          ];
          $form['spv']['plugin_wrapper'] += $form_elements;
        }
      }
    }
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $config = $this->configFactory->get('maestro.settings');
    $query = $this->requestStack->getCurrentRequest()->query;
    // We are detecting if we have a form where the incoming URL has a
    // parameter called "maestro" in it. The queueid may not exist.
    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));
    // Check if we're using a sitewide token.
    $sitewideToken = $config->get('maestro_sitewide_token');
    if ($sitewideToken != '') {
      // See if the token exists in the URL.
      $tokenValue = Html::escape($query->get($sitewideToken, ''));
      if ($tokenValue != '') {
        $taskStatus = NULL;
        $processStatus = NULL;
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

    // nodeIsInUse signifies if we're looking at a node edit page and it is
    // attached to a maestro workflow that is still active.
    $nodeIsInUse = FALSE;
    // Lets see if the node is being used by a maestro workflow.
    $build_info = $form_state->getBuildInfo();
    if (array_key_exists('base_form_id', $build_info) && $build_info['base_form_id'] == 'node_form') {
      $node = $form_state->getFormObject()->getEntity();
      if ($node->id()) {
        $storage = $this->entityTypeManager->getStorage('maestro_entity_identifiers');
        $entity_ids = $storage->getQuery()
          ->condition('entity_type', 'node')
          ->accessCheck(FALSE)
          ->condition('bundle', $node->getType())
          ->condition('entity_id', $node->id())
          ->execute();
        if (count($entity_ids)) {
          $record = $storage->load(current($entity_ids));
          if ($record) {
            $processRecord = MaestroEngine::getProcessEntryById($record->process_id->getString());
            if ($processRecord->complete->getString() == '0') {
              $nodeIsInUse = TRUE;
            }
          }
        }
      }
    }
    if ($nodeIsInUse && !($isMaestro > 0 && $queueID > 0)) {
      // Do we signal the user that saving this node outside of a maestro
      // controlled flow may cause issues? Do we use a hook to let devs set the
      // signal? Do we have another option on the task definition?
      $form['maestro_information'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Information about this content'),
        '#markup' => $this->t('This content is attached to an active workflow. Saving this form may alter the active workflow that relies on this content.
          Saving the content will not complete any open workflow tasks.'),
        '#weight' => -100,
      ];
    }

    // Url keys, execute assigned, it's a content type task.
    if (!($isMaestro > 0 && $queueID > 0)) {
      return;
    }
    $templateTask = MaestroEngine::getTemplateTaskByQueueID($queueID);
    if (!MaestroEngine::canUserExecuteTask($queueID, $this->currentUser->id()) || $templateTask['tasktype'] != 'MaestroContentType') {
      return;
    }
    $storage = $form_state->getStorage();
    // Populate this form if its a content type.
    if ($isMaestro == 1) {
      $contentTypes = $this->entityTypeManager->getStorage('node_type')->loadMultiple();
      if (array_key_exists('form_display', $storage)) {
        $thisForm = $storage['form_display']->get('bundle');
      }
      else {
        $thisForm = NULL;
      }

      // We have a content type match.
      if (array_key_exists($thisForm, $contentTypes) && $templateTask['data']['content_type'] == $thisForm) {
        // Add our fields to the content type.
        $form['maestro'] = [
          '#tree' => TRUE,
        ];

        $pvInfo = maestro_pv_info_render_array($templateTask, $queueID, -99);
        if (!empty($pvInfo)) {
          $form['maestro_pv_info'] = $pvInfo;
        }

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

        // Add our own submit handler to the submit, publish and unpublish
        // handlers.
        $form['actions']['submit']['#submit'][] = 'maestro_content_type_task_submit';
        $form['actions']['publish']['#submit'][] = 'maestro_content_type_task_submit';
        $form['actions']['unpublish']['#submit'][] = 'maestro_content_type_task_submit';
        // Now we add our own button that helps signify if we want to NOT end
        // this task, only if the template says so.
        $task = $templateTask;
        // The task's own Save label. This only runs for the form opened from
        // this Content Type task (gated above), never for ordinary content
        // editing.
        if (!empty($task['data']['save_label']) && isset($form['actions']['submit'])) {
          $form['actions']['submit']['#value'] = $task['data']['save_label'];
        }
        // Hide the Delete link on this task's form when the task says so (a UI
        // choice, not a permission).
        if (!empty($task['data']['hide_delete']) && isset($form['actions']['delete'])) {
          $form['actions']['delete']['#access'] = FALSE;
        }
        if (array_key_exists('save_edit_later', $task['data']) && $task['data']['save_edit_later'] == 1) {
          $form['actions']['save_edit_later'] = [
            '#type' => 'submit',
            '#value' => !empty($task['data']['save_edit_later_label']) ? $task['data']['save_edit_later_label'] : $this->t('Save and Edit Later'),
            // Its own name, so Drupal never confuses it with the Save button
            // whatever the labels. maestro_content_type_task_submit()
            // recognises it by its element ID, not its label.
            '#name' => 'maestro_save_edit_later',
            '#submit' => $form['actions']['submit']['#submit'],
          ];
        }
        // Reject button, only when editing existing content: there is nothing
        // to reject on node/add.
        $formObject = $form_state->getFormObject();
        $isExistingContent = method_exists($formObject, 'getEntity') && !$formObject->getEntity()->isNew();
        if (!empty($task['data']['reject_on_edit']) && $isExistingContent) {
          $form['actions']['maestro_reject'] = [
            '#type' => 'submit',
            '#value' => !empty($task['data']['reject_on_edit_label']) ? $task['data']['reject_on_edit_label'] : $this->t('Reject'),
            // Own name so Drupal never confuses it with the Save button
            // whatever the labels.
            '#name' => 'maestro_reject',
            // Rejecting discards the edits, so skip the content form's
            // validation and saving.
            '#limit_validation_errors' => [],
            '#submit' => ['maestro_content_type_task_reject_submit'],
            '#weight' => 50,
          ];
        }
      }
    }
  }

}
