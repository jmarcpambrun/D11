<?php

namespace Drupal\maestro\Plugin\EngineTasks;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro\Form\MaestroExecuteInteractive;
use Drupal\maestro\MaestroEngineTaskInterface;
use Drupal\maestro\MaestroTaskTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Maestro Content Type Task Plugin.
 *
 * The plugin annotations below should include:
 * id: The task type ID for this task.  For Maestro tasks, this is Maestro[TaskType].
 *     So for example, the start task shipped by Maestro is MaestroStart.
 *     The Maestro End task has an id of MaestroEnd
 *     Those task IDs are what's used in the engine when a task is injected into the queue.
 *
 * @Plugin(
 *   id = "MaestroContentType",
 *   task_description = @Translation("The Maestro Engine's content type task."),
 * )
 */
class MaestroContentTypeTask extends PluginBase implements MaestroEngineTaskInterface, ContainerFactoryPluginInterface {

  use MaestroTaskTrait;

  /**
   * Constructor.
   *
   * @param array $configuration
   *   The process ID and queue ID, as passed by MaestroEngine::getPluginTask().
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->processID = $configuration[0] ?? 0;
    $this->queueID = $configuration[1] ?? 0;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritDoc}
   */
  public function isInteractive() {
    return TRUE;
  }

  /**
   * {@inheritDoc}
   */
  public function shortDescription() {
    return $this->t('Content Type Task');
  }

  /**
   * {@inheritDoc}
   */
  public function description() {
    return $this->t('Content Type Task.');
  }

  /**
   * {@inheritDoc}
   *
   * @see \Drupal\Component\Plugin\PluginBase::getPluginId()
   */
  public function getPluginId() {
    return 'MaestroContentType';
  }

  /**
   * {@inheritDoc}
   */
  public function getTaskColours() {
    return '#0000ff';
  }

  /**
   * Part of the ExecutableInterface
   * Execution of the interactive task does nothing except for setting the run_once flag
   * {@inheritdoc}.
   */
  public function execute() {
    // Need to set the run_once flag here
    // as interactive and content type tasks are executed and completed by the user using the Maestro API.
    $queueRecord = $this->entityTypeManager->getStorage('maestro_queue')->load($this->queueID);
    $queueRecord->set('run_once', 1);
    $queueRecord->save();

    return FALSE;
  }

  /**
   * {@inheritDoc}
   */
  public function getExecutableForm($modal, MaestroExecuteInteractive $parent) {
    // we'll use the handler to determine what to do here.
  }

  /**
   * {@inheritDoc}
   */
  public function handleExecuteSubmit(array &$form, FormStateInterface $form_state) {

  }

  /**
   * {@inheritDoc}
   */
  public function getTaskEditForm(array $task, $templateMachineName) {
    $form = [
      '#markup' => $this->t('Content Type Task Edit'),
    ];

    $form['content_type'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Content type'),
      '#description' => $this->t('The content type for this task to use.'),
      '#default_value' => isset($task['data']['content_type']) ? $task['data']['content_type'] : '',
      '#required' => TRUE,
    ];

    $form['unique_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Give this piece of content a unique identifier'),
      '#description' => $this->t('This identifier is stored along with its ID to allow you to recall it when filled in.'),
      '#default_value' => isset($task['data']['unique_id']) ? $task['data']['unique_id'] : '',
      '#required' => TRUE,
    ];

    $form['save_edit_later'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show a Save and Edit Later button on the content type form.'),
      '#description' => $this->t('The Save and Edit Later button saves the content to the entity identifiers and the task remains uncompleted.'),
      '#default_value' => isset($task['data']['save_edit_later']) ? $task['data']['save_edit_later'] : 0,
      '#required' => FALSE,
    ];

    // Button labels, used only on this task's own content form (see MaestroFormHooks::formAlter()).
    $form['save_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Save button label'),
      '#description' => $this->t('The label of the content form\'s Save button when it is opened from this task. Saving completes the task. Leave empty to keep "@default".', ['@default' => $this->t('Save')]),
      '#default_value' => $task['data']['save_label'] ?? '',
      '#maxlength' => 64,
      '#required' => FALSE,
    ];

    $form['save_edit_later_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Save and Edit Later button label'),
      '#description' => $this->t('Leave empty to keep "@default".', ['@default' => $this->t('Save and Edit Later')]),
      '#default_value' => $task['data']['save_edit_later_label'] ?? '',
      '#maxlength' => 64,
      '#required' => FALSE,
      '#states' => [
        'visible' => [':input[name="save_edit_later"]' => ['checked' => TRUE]],
      ],
    ];

    $form['hide_delete'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide the Delete link on the content form.'),
      '#description' => $this->t('Only on the form opened from this task. This hides the link, it does not remove permission: people allowed to delete the content can still do so elsewhere, such as its Delete tab.'),
      '#default_value' => $task['data']['hide_delete'] ?? 0,
      '#required' => FALSE,
    ];

    $form['reject_on_edit'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show a Reject button on the content edit form.'),
      '#description' => $this->t('Only on the edit form of existing content opened from this task. Rejecting does not save the content: it completes the task with a cancelled status, the same as the Reject button shown when viewing, and redirects to the Reject Redirect To Location if set, otherwise to the Default Return Path.'),
      '#default_value' => $task['data']['reject_on_edit'] ?? 0,
      '#required' => FALSE,
    ];

    $form['reject_on_edit_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reject button label (edit form)'),
      '#description' => $this->t('Leave empty to keep "@default".', ['@default' => $this->t('Reject')]),
      '#default_value' => $task['data']['reject_on_edit_label'] ?? '',
      '#maxlength' => 64,
      '#required' => FALSE,
      '#states' => [
        'visible' => [':input[name="reject_on_edit"]' => ['checked' => TRUE]],
      ],
    ];

    $form['link_to_edit'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Link to the Edit page of the content in the task console.'),
      '#description' => $this->t('When checked, the edit node page will be shown.  Unchecked means the view page is shown.'),
      '#default_value' => isset($task['data']['link_to_edit']) ? $task['data']['link_to_edit'] : 0,
      '#required' => FALSE,
    ];

    $form['show_maestro_buttons_on_view'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the Maestro Accept and Reject buttons when viewing a content type.'),
      '#description' => $this->t('When checked, the accept and reject buttons will appear when viewing a content type task. The Accept and Reject labels can be overridden.'),
      '#default_value' => isset($task['data']['show_maestro_buttons_on_view']) ? $task['data']['show_maestro_buttons_on_view'] : 0,
      '#required' => FALSE,
    ];

    $variables = MaestroEngine::getTemplateVariables($templateMachineName);
    $options = ['' => $this->t('- None -')];
    foreach ($variables as $variableName => $arr) {
      $options[$variableName] = $variableName;
    }
    $form['show_maestro_pv_info'] = [
      '#type' => 'select',
      '#title' => $this->t('Show Process Variable Information'),
      '#description' => $this->t('If set, the process variable information will be shown to the end user on page display.'),
      '#required' => FALSE,
      '#default_value' => $task['data']['show_maestro_pv_info'] ?? '',
      '#options' => $options,
    ];

    $form['view_buttons'] = [
      '#type' => 'fieldset',
      '#states' => [
        'visible' => [
          ':input[name="show_maestro_buttons_on_view"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['view_buttons']['accept_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Accept Label'),
      '#description' => $this->t('The label applied to the accept button when viewing the content type managed by this task.'),
      '#default_value' => isset($task['data']['accept_label']) ? $task['data']['accept_label'] : '',
      '#size' => 15,
      '#states' => [
        'visible' => [
          ':input[name="show_maestro_buttons_on_view"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['view_buttons']['accept_redirect_to'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Accept Redirect To Location'),
      '#description' => $this->t('The URL location to redirect to when the accept button is pressed.'),
      '#default_value' => isset($task['data']['accept_redirect_to']) ? $task['data']['accept_redirect_to'] : '',
      '#states' => [
        'visible' => [
          ':input[name="show_maestro_buttons_on_view"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['view_buttons']['reject_label'] = [
      '#type' => 'textfield',
      '#default_value' => isset($task['data']['reject_label']) ? $task['data']['reject_label'] : '',
      '#title' => $this->t('Reject Label'),
      '#size' => 15,
      '#description' => $this->t('The label applied to the reject button when viewing the content type managed by this task.'),
      '#states' => [
        'visible' => [
          ':input[name="show_maestro_buttons_on_view"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['view_buttons']['reject_redirect_to'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reject Redirect To Location'),
      '#description' => $this->t('The URL location to redirect to when the reject button is pressed.'),
      '#default_value' => isset($task['data']['reject_redirect_to']) ? $task['data']['reject_redirect_to'] : '',
      '#states' => [
        'visible' => [
          ':input[name="show_maestro_buttons_on_view"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['view_buttons']['supply_maestro_ids_in_url'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Supply the maestro=1 and queueid=xxx URL parameters for the accept and reject buttons.'),
      '#description' => $this->t('When checked, the URL redirected to for accept or reject will have the Maestro url parameters embedded in it.'),
      '#default_value' => isset($task['data']['supply_maestro_ids_in_url']) ? $task['data']['supply_maestro_ids_in_url'] : 0,
      '#required' => FALSE,
    ];

    $form['redirect_to'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Default Return Path'),
      '#description' => $this->t('When saving a new piece of content or when viewing content that does not have the accept or reject redirect paths set, you can specify where your return path should go upon task completion.'),
      '#default_value' => isset($task['data']['redirect_to']) ? $task['data']['redirect_to'] : 'taskconsole',
      '#required' => TRUE,
    ];

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function validateTaskEditForm(array &$form, FormStateInterface $form_state) {
    // Drupal tells the content form's buttons apart partly by their label, so the labels
    // shown on that form must all differ.
    $save = trim((string) $form_state->getValue('save_label')) ?: (string) $this->t('Save');
    $taken = [mb_strtolower((string) $this->t('Preview')), mb_strtolower((string) $this->t('Delete'))];
    if (in_array(mb_strtolower($save), $taken, TRUE)) {
      $form_state->setErrorByName('save_label', $this->t('The Save button label cannot be "@label": the content form already has a button with that label.', ['@label' => $save]));
    }
    if ($form_state->getValue('save_edit_later')) {
      $later = trim((string) $form_state->getValue('save_edit_later_label')) ?: (string) $this->t('Save and Edit Later');
      if (in_array(mb_strtolower($later), array_merge($taken, [mb_strtolower($save)]), TRUE)) {
        $form_state->setErrorByName('save_edit_later_label', $this->t('The Save and Edit Later button label must be different from the other buttons on the content form, including the Save button ("@save").', ['@save' => $save]));
      }
      $taken[] = mb_strtolower($later);
    }
    if ($form_state->getValue('reject_on_edit')) {
      $reject = trim((string) $form_state->getValue('reject_on_edit_label')) ?: (string) $this->t('Reject');
      if (in_array(mb_strtolower($reject), array_merge($taken, [mb_strtolower($save)]), TRUE)) {
        $form_state->setErrorByName('reject_on_edit_label', $this->t('The Reject button label must be different from the other buttons on the content form, including the Save button ("@save").', ['@save' => $save]));
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function prepareTaskForSave(array &$form, FormStateInterface $form_state, array &$task) {
    $task['data']['unique_id'] = $form_state->getValue('unique_id');
    $task['data']['content_type'] = $form_state->getValue('content_type');
    $task['data']['save_edit_later'] = $form_state->getValue('save_edit_later');
    $task['data']['save_label'] = trim((string) $form_state->getValue('save_label'));
    $task['data']['save_edit_later_label'] = trim((string) $form_state->getValue('save_edit_later_label'));
    $task['data']['hide_delete'] = (int) $form_state->getValue('hide_delete');
    $task['data']['reject_on_edit'] = (int) $form_state->getValue('reject_on_edit');
    $task['data']['reject_on_edit_label'] = trim((string) $form_state->getValue('reject_on_edit_label'));
    $task['data']['link_to_edit'] = $form_state->getValue('link_to_edit');
    $task['data']['show_maestro_buttons_on_view'] = $form_state->getValue('show_maestro_buttons_on_view');
    $task['data']['accept_label'] = $form_state->getValue('accept_label');
    $task['data']['reject_label'] = $form_state->getValue('reject_label');
    $task['data']['accept_redirect_to'] = $form_state->getValue('accept_redirect_to');
    $task['data']['reject_redirect_to'] = $form_state->getValue('reject_redirect_to');
    $task['data']['supply_maestro_ids_in_url'] = $form_state->getValue('supply_maestro_ids_in_url');
    $task['data']['show_maestro_pv_info'] = $form_state->getValue('show_maestro_pv_info');

    $redirect = $form_state->getValue('redirect_to');
    if (isset($redirect)) {
      $task['data']['redirect_to'] = $redirect;
    }
    else {
      $task['data']['redirect_to'] = '';
    }

    // We create our own handler here based on the content type and signify that it is maestro based
    // This is the NODE ADD handler.  We alter this in a post-assignment hook if the entity identifier already exists in maestro.module
    // see maestro_maestro_post_production_assignments.
    $task['handler'] = '/node/add/' . $form_state->getValue('content_type') . '?maestro=1';

  }

  /**
   * {@inheritDoc}
   */
  public function performValidityCheck(array &$validation_failure_tasks, array &$validation_information_tasks, array $task) {
    if ((array_key_exists('unique_id', $task['data']) && $task['data']['unique_id'] == '')  || !array_key_exists('unique_id', $task['data'])) {
      $validation_failure_tasks[] = [
        'taskID' => $task['id'],
        'taskLabel' => $task['label'],
        'reason' => $this->t('The Content Type Task has not been set up properly.  The "unique identifier" option is missing and thus the engine will be unable to execute this task.'),
      ];
    }

    if ((array_key_exists('content_type', $task['data']) && $task['data']['content_type'] == '')  || !array_key_exists('content_type', $task['data'])) {
      $validation_failure_tasks[] = [
        'taskID' => $task['id'],
        'taskLabel' => $task['label'],
        'reason' => $this->t('The Content Type Task has not been set up properly.  The "content type" option is missing and thus the engine will be unable to execute this task.'),
      ];
    }

    if ((array_key_exists('redirect_to', $task['data']) && $task['data']['redirect_to'] == '')  || !array_key_exists('redirect_to', $task['data'])) {
      $validation_failure_tasks[] = [
        'taskID' => $task['id'],
        'taskLabel' => $task['label'],
        'reason' => $this->t('The Content Type Task has not been set up properly.  The "Return Path" option is missing and thus the engine will be unable to execute this task.'),
      ];
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getTemplateBuilderCapabilities() {
    return ['edit', 'drawlineto', 'removelines', 'remove'];
  }

}
