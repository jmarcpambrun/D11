<?php

declare(strict_types=1);

namespace Drupal\pathologic;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * The settings form.
 */
class PathologicSettingsForm extends ConfigFormBase {

  use PathologicCommonSettingsTrait;

  /**
   * Returns a unique string identifying the form.
   *
   * The returned ID should be a unique string that can be a valid PHP function
   * name, since it's used in hook implementation names such as
   * hook_form_FORM_ID_alter().
   *
   * @return string
   *   The unique string identifying the form.
   */
  public function getFormId() {
    return 'pathologic_settings';
  }

  /**
   * Form constructor.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The form structure.
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('pathologic.settings');

    $form['reminder'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('Reminder: The settings on this form only affect text formats for which Pathologic is configured to use the global Pathologic settings; if it&rsquo;s configured to use per-format settings, these settings will have no effect.') . '</p>',
      '#weight' => 0,
    ];

    $defaults = [
      'protocol_style' => $config->get('protocol_style'),
      'local_paths' => $config->get('local_paths'),
      'keep_language_prefix' => $config->get('keep_language_prefix'),
    ];
    $form += $this->commonPathologicSettingsForm($defaults);

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('pathologic.settings')
      ->set('protocol_style', $form_state->getValue('protocol_style'))
      ->set('local_paths', $form_state->getValue('local_paths'))
      ->set('keep_language_prefix', $form_state->getValue('keep_language_prefix'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * Gets the configuration names that will be editable.
   *
   * @return array
   *   An array of configuration object names that are editable if called in
   *   conjunction with the trait's config() method.
   */
  protected function getEditableConfigNames() {
    return [
      'pathologic.settings',
    ];
  }

}
