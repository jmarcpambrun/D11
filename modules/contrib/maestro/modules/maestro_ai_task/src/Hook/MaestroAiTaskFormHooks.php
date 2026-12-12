<?php

namespace Drupal\maestro_ai_task\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro_ai_task\MaestroAiTaskAPI\MaestroAiTaskAPI;

/**
 * Form hook implementations for maestro_ai_task.
 */
class MaestroAiTaskFormHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    if ($form_id == 'template_builder') {
      $markup = $form['task_legend']['#markup'];
      $markup .= '<div class="legend-task legend-ai-task"></div>' .
        '<div class="legend-information clearfix">' .
        '<div class="legend-information-title">' . $this->t('Maestro AI Task') . '</div>' .
        '<div class="legend-information-explanation">' . $this->t('AI-enabled task allowing Maestro to use AI to execute configured prompts.') . '</div>' .
        '</div>';
      $form['task_legend']['#markup'] = $markup;
      $form['#attached']['library'][] = 'maestro_ai_task/maestro_ai_task_css';
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for template_edit_task.
   *
   * Manages the AI task capabilities on the template edit task form.
   */
  #[Hook('form_template_edit_task_alter')]
  public function formTemplateEditTaskAlter(&$form, FormStateInterface $form_state): void {
    // Make sure this is a Maestro AI Task.
    $taskID = $form['task_id']['#default_value'] ?? NULL;
    $templateMachineName = $form['template_machine_name']['#default_value'] ?? NULL;
    // getTemplateTaskByID returns FALSE if the templateMachineName is
    // NULL/blank.
    $template_task = MaestroEngine::getTemplateTaskByID($templateMachineName, $taskID);
    if (!$template_task || ($template_task['tasktype'] ?? NULL) != 'MaestroAITask') {
      return;
    }
    // See if this is an ajax operation for the ai provider field.
    $triggering_element = $form_state->getTriggeringElement();
    if (!$triggering_element || $triggering_element['#name'] != 'ai_provider') {
      return;
    }
    $selected_provider = $triggering_element['#value'];
    $form['ai_provider']['#value'] = $selected_provider;
    $form['ai_provider']['#default_value'] = $selected_provider;

    // For potential use in our Maestro AI Task Capabilities plugins, we can
    // store the template task and template machine name in the form state
    // storage.
    $storage = $form_state->getStorage();
    $storage['templateTask'] = $template_task;
    $storage['templateMachineName'] = $templateMachineName;
    $form_state->setStorage($storage);

    // Blank out the capabilities wrapper.
    $form['capabilities_wrapper'] = [
      '#type' => 'fieldset',
      '#prefix' => '<div id="ai-provider-ajax-refresh-wrapper"',
      '#suffix' => '</div>',
    ];

    $selected_provider = $form['ai_provider']['#value'];
    $form_state_storage = $form_state->getStorage();
    $task = $form_state_storage['templateTask'] ?? NULL;
    $templateMachineName = $form_state_storage['templateMachineName'] ?? NULL;

    /** @var \Drupal\maestro_ai_task\MaestroAiTaskCapabilitiesPluginBase $maestro_capability */
    $maestro_capability = MaestroAiTaskAPI::createMaestroAiTaskCapabilityPlugin(
      $selected_provider,
      [
        'task' => $task,
        'templateMachineName' => $templateMachineName,
        'form_state' => $form_state,
        'form' => $form,
      ]
    );
    if (!$maestro_capability) {
      return;
    }
    // We have a valid Maestro AI Task capability. Let's execute and add to our
    // capabilities wrapper.
    $ai_capability_form_elements = $maestro_capability->getMaestroAiTaskConfigFormElements();

    // Let the chosen Maestro AI Task Capability determine if we can have a
    // response set.
    if ($maestro_capability->allowConfigurableReturnFormat()) {
      $ai_capability_form_elements['ai_return_format'] = [
        '#type' => 'select',
        '#title' => $this->t('Return format from the AI Call'),
        '#description' => $this->t('Default is JSON as a Yes/No string. See documentation for more examples'),
        '#options' => _maestroAiTaskReturnFormatOptions(),
        '#required' => TRUE,
        '#default_value' => $task['data']['ai']['ai_return_format'] ?? 'json_yes_no',
      ];

      $ai_capability_form_elements['ai_return_custom_format'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Custom return format'),
        '#default_value' => $task['data']['ai']['ai_return_custom_format'] ?? '',
        '#required' => FALSE,
        '#description' => $this->t('The custom format that you wish to return the information as. <strong>Please note that the return format you specify may not be supported by the AI Configuration you\'ve chosen.</strong>'),
        '#states' => [
          // Show this textfield only if the select box above has 'custom'
          // chosen.
          'visible' => [
            ':input[name="ai_return_format"]' => ['value' => 'custom'],
          ],
        ],
      ];
    }
    else {
      $ai_capability_form_elements['ai_return_format'] = [
        '#type' => 'hidden',
        '#value' => '',
        '#default_value' => '',
      ];

      $ai_capability_form_elements['ai_return_custom_format'] = [
        '#type' => 'hidden',
        '#value' => '',
        '#default_value' => '',
      ];
    }

    $form['capabilities_wrapper'] += $ai_capability_form_elements;
  }

}
