<?php

namespace Drupal\maestro_trace_archive\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Form hook implementations for maestro_trace_archive.
 */
class MaestroTraceArchiveFormHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for the main Maestro settings form.
   */
  #[Hook('form_maestro_admin_settings_alter')]
  public function formMaestroAdminSettingsAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $config = $this->configFactory->get('maestro_trace_archive.settings');

    $form['maestro_trace_archive'] = [
      '#type' => 'details',
      '#title' => $this->t('Maestro Trace Archive'),
      '#open' => TRUE,
      '#description' => $this->t('Trace snapshots are captured before and after every task executes and can grow the database quickly. Snapshots older than the age below are deleted on cron. Set the number to 0 to keep snapshots forever. <b>Trace snapshots can consume a great deal of database space if kept for long periods of time!</b>'),
    ];

    $form['maestro_trace_archive']['container'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['container-inline']],
    ];

    $form['maestro_trace_archive']['container']['maestro_trace_archive_prune_age_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Delete trace snapshots older than'),
      '#min' => 0,
      '#step' => 1,
      '#size' => 5,
      '#default_value' => $config->get('prune_age_value') ?? 1,
      '#required' => TRUE,
    ];

    $form['maestro_trace_archive']['container']['maestro_trace_archive_prune_age_unit'] = [
      '#type' => 'select',
      '#title' => $this->t('Unit'),
      '#title_display' => 'invisible',
      '#options' => _maestro_trace_archive_prune_units(),
      '#default_value' => $config->get('prune_age_unit') ?? 'weeks',
    ];

    $form['#submit'][] = '_maestro_trace_archive_settings_submit';
  }

}
