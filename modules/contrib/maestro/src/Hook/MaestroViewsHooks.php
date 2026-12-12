<?php

namespace Drupal\maestro\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\views\Plugin\views\argument\ArgumentPluginBase;
use Drupal\views\ViewExecutable;

/**
 * Views hook implementations for maestro.
 */
class MaestroViewsHooks {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    $data['maestro_process']['initiator_username'] = [
      'title' => $this->t('Initiator'),
      'group' => $this->t('Maestro Process'),
      'field' => [
        'title' => $this->t('The initiator of the process.'),
        'help' => $this->t('Translates the UID into a username for display.'),
        'id' => 'maestro_process_initiator_user',
      ],
    ];

    $data['maestro_process']['completed'] = [
      'title' => $this->t('Completed Time'),
      'group' => $this->t('Maestro Process'),
      'field' => [
        'title' => $this->t('The completed time of the process.'),
        'help' => $this->t('Shows a time if complete or blank if incomplete.'),
        'id' => 'maestro_process_completed_time',
      ],
    ];

    $data['maestro_process']['template_id_filter'] = [
      'title' => $this->t('Maestro Template Name'),
      'group' => $this->t('Maestro Process'),
      'filter' => [
        'title' => $this->t('Filter by Maestro Template Name'),
        'help' => $this->t('Provides a custom drop-down filter for filtering on template names/ids.'),
        'field' => 'template_id',
        'id' => 'maestro_process_template_filter',
      ],
    ];

    $data['maestro_production_assignments']['assignment_filter'] = [
      'title' => $this->t('Filter by current user in assignments'),
      'group' => $this->t('Maestro Production Assignments'),
      'filter' => [
        'title' => $this->t('Filters by the current user\'s name and role in the Production Assignments entity'),
        'help' => $this->t('Provides a filter to filter by the current user\'s name and role in the Production Assignments entity.'),
        'field' => 'assign_id',
        'id' => 'maestro_assignment_filter',
      ],
    ];

    $data['maestro_process']['admin_operations'] = [
      'title' => $this->t('Admin Operations'),
      'group' => $this->t('Maestro Process'),
      'field' => [
        'title' => $this->t('Administrative Operations'),
        'help' => $this->t('Provides Process based admin operations.'),
        'id' => 'maestro_admin_operations',
      ],
    ];

    $data['maestro_process']['process_details'] = [
      'title' => $this->t('Maestro Process Details'),
      'group' => $this->t('Maestro Process'),
      'field' => [
        'title' => $this->t('Show the Maestro Process Details'),
        'help' => $this->t('Shows the status bar (if applicable) and any views configured.'),
        'id' => 'maestro_process_process_details',
      ],
    ];

    $data['maestro_queue']['active_handler'] = [
      'title' => $this->t('Active Handler'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('The Active Task Handler'),
        'help' => $this->t('Tries to provide a link to the appropriate handler.'),
        'id' => 'maestro_active_handler',
      ],
    ];

    $data['maestro_queue']['assigned_to_current_user'] = [
      'title' => $this->t('Assigned to the current user'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('Assigned to the current user'),
        'help' => $this->t('Whether the person viewing can run the task, by name or through a role. Hidden, it can set a row class through its replacement token.'),
        'id' => 'maestro_assigned_to_current_user',
      ],
    ];

    $data['maestro_queue']['stage_label'] = [
      'title' => $this->t('Stage label from the template'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('Stage label from the template'),
        'help' => $this->t("The template's label for the workflow status stage the task belongs to. Empty for tasks in no stage."),
        'id' => 'maestro_queue_stage_label',
      ],
    ];

    $data['maestro_process']['entity_identifiers'] = [
      'title' => $this->t('Entity identifiers'),
      'group' => $this->t('Maestro Process'),
      'relationship' => [
        'title' => $this->t('Entity identifiers of the process'),
        'help' => $this->t('The entities attached to the process: one row per entity. Not required: a process without entities still gives a row.'),
        'base' => 'maestro_entity_identifiers',
        'base field' => 'process_id',
        'field' => 'process_id',
        'id' => 'standard',
        'label' => $this->t('Entity identifiers'),
      ],
    ];

    $data['maestro_process_status']['stage_label'] = [
      'title' => $this->t('Stage label from the template'),
      'group' => $this->t('Maestro Process Status'),
      'field' => [
        'title' => $this->t('Stage label from the template'),
        'help' => $this->t("The stage's label as its template defines it, the same for every process in the stage. The stage message on each row follows the path that process took."),
        'id' => 'maestro_process_status_stage_label',
      ],
    ];

    $data['maestro_queue']['active_assignments'] = [
      'title' => $this->t('Active Assignments'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('The Active Assignees of this task'),
        'help' => $this->t('Lists those assigned to the current task being listed.'),
        'id' => 'maestro_active_assignments',
      ],
    ];

    $data['maestro_queue']['admin_operations'] = [
      'title' => $this->t('Admin Operations'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('Administrative Operations'),
        'help' => $this->t('Provides links to do things such as task reassignment, tracing of processes etc..'),
        'id' => 'maestro_admin_operations',
      ],
    ];

    $data['maestro_queue']['completion_time'] = [
      'title' => $this->t('Formatted Completion Time'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('Formatted Completion Time'),
        'help' => $this->t("Provides the completion time in the user's default time format"),
        'id' => 'maestro_completed_timestamp',
      ],
    ];

    $data['maestro_queue']['started_time'] = [
      'title' => $this->t('Formatted Started Time'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('Formatted Started Time'),
        'help' => $this->t("Provides the started time in the user's default time format"),
        'id' => 'maestro_started_timestamp',
      ],
    ];

    $data['maestro_queue']['who_completed'] = [
      'title' => $this->t('Who completed the task'),
      'group' => $this->t('Maestro Queue'),
      'field' => [
        'title' => $this->t('The user who completed the task'),
        'help' => $this->t('Provides a few options to show who completed the task.'),
        'id' => 'maestro_user_who_completed',
      ],
    ];

    $data['maestro_entity_identifiers']['entity_label'] = [
      'title' => $this->t('Label of the Entity'),
      'group' => $this->t('Maestro Entity Identifiers'),
      'field' => [
        'title' => $this->t('Label of the Entity'),
        'help' => $this->t('Provides the label of the entity which is pointed to by the entity identifiers entry.'),
        'id' => 'maestro_entity_identifiers_label',
      ],
    ];

    $data['maestro_entity_identifiers']['entity_edit_link'] = [
      'title' => $this->t('Edit Link to Entity'),
      'group' => $this->t('Maestro Entity Identifiers'),
      'field' => [
        'title' => $this->t('Edit Link to Entity'),
        'help' => $this->t('If the user has the rights to edit, an edit link is generated.'),
        'id' => 'maestro_entity_identifiers_edit_link',
      ],
    ];
  }

  /**
   * Implements hook_views_post_build().
   *
   * A process's template is stored as its machine name, so a template
   * contextual filter can only title a view with that. Add a
   * {{ arguments.ID__label }} replacement token holding the template's label.
   * Views replaces title tokens when the title is rendered, after the build,
   * so the token sits alongside the core arguments and raw_arguments ones.
   */
  #[Hook('views_post_build')]
  public function viewsPostBuild(ViewExecutable $view): void {
    $storage = $this->entityTypeManager->getStorage('maestro_template');
    foreach ($view->argument as $id => $argument) {
      if (!$this->isTemplateArgument($argument) || !isset($argument->argument)) {
        continue;
      }
      $template = $storage->load((string) $argument->getValue());
      $view->build_info['substitutions']['{{ arguments.' . $id . '__label }}'] = $template ? (string) $template->label() : '';
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_ui_config_item_form.
   *
   * Lists the template label token in a contextual filter's replacement
   * patterns.
   */
  #[Hook('form_views_ui_config_item_form_alter')]
  public function formViewsUiConfigItemFormAlter(array &$form, FormStateInterface $form_state): void {
    $handler = $form_state->get('handler');
    if (!$handler instanceof ArgumentPluginBase || !isset($form['options']['token_help']['#value'])) {
      return;
    }
    $items = [];
    foreach ($handler->view->display_handler->getHandlers('argument') as $id => $argument) {
      if ($this->isTemplateArgument($argument)) {
        $items[] = '{{ arguments.' . $id . '__label }} == ' . $this->t('@argument template label', ['@argument' => $argument->adminLabel()]);
      }
    }
    if ($items) {
      $form['options']['token_help']['#value'][] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Maestro'),
        '#items' => $items,
      ];
    }
  }

  /**
   * Whether a contextual filter is on a Maestro process's template.
   */
  protected function isTemplateArgument(object $argument): bool {
    return $argument instanceof ArgumentPluginBase
      && $argument->table === 'maestro_process'
      && $argument->realField === 'template_id';
  }

}
