<?php

namespace Drupal\computed_field\Element;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\computed_field\Utility\NestedArrayRecursive;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Element\FormElementBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Form element for selecting and configuring a computed field plugin.
 *
 * @todo Replace this with Plugin module when
 * https://www.drupal.org/project/plugin/issues/3197304 is fixed. Any changes to
 * this class should be submitted to the merge request on that issue.
 *
 * This automatically fills in default values in the form from the plugin's
 * buildConfigurationForm(), using values in its own '#default_value' property.
 * Default values set by the plugin's buildConfigurationForm() will be
 * respected.
 *
 * The plugin's submitConfigurationForm() method is not called, because of how
 * form element submission is handled by FormAPI. Values are saved based on the
 * plugin form's structure. If a plugin needs the form structure and the
 * configuration structure to differ, it can set form values in
 * validateConfigurationForm().
 *
 * @FormElement("computed_field")
 */
#[FormElement('computed_field')]
class ComputedFieldPlugin extends FormElementBase {

  /**
   * {@inheritdoc}
   */
  public function getInfo() {
    $class = static::class;

    return [
      '#input' => TRUE,
      '#element_validate' => [
        [$class, 'validatePluginConfiguration'],
      ],
      '#process' => [
        [$class, 'processPlugin'],
      ],
      '#options_element_type' => 'select',
    ];
  }

  /**
   * Process callback.
   */
  public static function processPlugin(&$element, FormStateInterface $form_state, &$complete_form) {
    $element['#tree'] = TRUE;

    // Show the plugin configuration subform inside a details element.
    $container_html_id = Html::getUniqueId('ajax-link');
    $element['container'] = [
      '#type' => 'details',
      '#open' => TRUE,
      '#title' => $element['#title'] ?? '',
      '#attributes' => ['id' => $container_html_id],
    ];

    // Explicitly set the '#parents' on the two form elements inside the
    // container element, so that there isn't a 'container' level in the form
    // values that we have to get rid of.
    $plugin_id_parents = [...$element['#parents'], 'plugin_id'];

    if (empty($form_state->getValue($plugin_id_parents))) {
      $selected_plugin_id = $element['#default_value']['plugin_id'] ?? '';
    }
    else {
      // Get the value if it already exists.
      $selected_plugin_id = $form_state->getValue($plugin_id_parents);
    }

    $element['container']['plugin_id'] = [
      '#type' => $element['#options_element_type'],
      '#title' => $element['#title'] ?? '',
      '#options' => [],
      '#empty_value' => '',
      '#required' => $element['#required'],
      '#default_value' => $selected_plugin_id,
      '#parents' => $plugin_id_parents,
      '#ajax' => [
        'callback' => [static::class, 'pluginDropdownCallback'],
        'wrapper' => $container_html_id,
        'options' => [
          // Pass the array parents to the AJAX callback in a query parameter,
          // so that it can determine where in the form our element is located.
          'query' => [
            'element_parents' => implode('/', $element['#array_parents']),
          ],
        ],
      ],
    ];

    // Build the plugin options.
    $options = [];

    $plugins_method = $element['#plugins_method'] ?? 'getDefinitions';
    foreach (static::getPluginManager()->{$plugins_method}() as $plugin_id => $plugin_definition) {
      $options[$plugin_id] = $plugin_definition['label'];

      // Add plugin descriptions to radios, if they exist.
      if (isset($plugin_definition['description']) && $element['#options_element_type'] == 'radios') {
        $element['container']['plugin_id'][$plugin_id]['#description'] = $plugin_definition['description'];
      }
    }
    natcasesort($options);
    $element['container']['plugin_id']['#options'] = $options;

    // Add the plugin's configuration form, if it provides one.
    if ($selected_plugin_id) {
      $plugin = static::getPluginManager()->createInstance($selected_plugin_id);
      if ($plugin instanceof PluginFormInterface && $plugin instanceof ConfigurableInterface) {
        // Set the default value from the form element into the plugin, so that
        // the defaults from the form element are merged with the plugin's
        // defaults. From this point on, the authority on the plugin's
        // configuration is the configuration held by the plugin object. We use
        // setConfiguration() as
        // \Drupal\Component\Plugin\PluginBase::__construct() does not call
        // defaultConfiguration().
        $plugin->setConfiguration($element['#default_value']['plugin_configuration']?? []);

        $plugin_configuration_parents = [...$element['#parents'], 'plugin_configuration'];

        $plugin_subform = [
          '#parents' => $plugin_configuration_parents,
        ];

        $element['container']['plugin_configuration'] = $plugin->buildConfigurationForm($plugin_subform, SubformState::createForSubform($plugin_subform, $element, $form_state));

        // If this is the original load of the form, set the default values on
        // the plugin configuration.
        if (isset($element['#default_value']['plugin_id']) && $element['#default_value']['plugin_id'] == $selected_plugin_id) {
          $plugin_configuration_form = &$element['container']['plugin_configuration'];

          // Recurse into nested configuration values.
          $plugin_configuration = $plugin->getConfiguration();
          NestedArrayRecursive::arrayWalkNested($plugin_configuration, function ($value, $parents) use (&$plugin_configuration_form) {
            $default_value_parents = $parents;
            $default_value_parents[] = '#default_value';

            // Allow plugin forms to set default values themselves.
            $default_value_key_exists = NULL;
            NestedArray::getValue($plugin_configuration_form, $default_value_parents, $default_value_key_exists);

            if (!$default_value_key_exists) {
              NestedArray::setValue($plugin_configuration_form, $default_value_parents, $value);
            }
          });
        }
      }
      else {
        $element['container']['plugin_configuration'] = [
          '#markup' => t("The @label plugin has no configuration.", [
            '@label' => $plugin->getPluginDefinition()['label'],
          ]),
        ];
      }
    }

    return $element;
  }

  /**
   * AJAX callback for the plugin ID select element.
   */
  public static function pluginDropdownCallback(&$form, FormStateInterface &$form_state, Request $request) {
    $form_parents = explode('/', $request->query->get('element_parents'));

    // Sanitize form parents before using them.
    $form_parents = array_filter($form_parents, [Element::class, 'child']);

    // Retrieve the element to be rendered.
    $form = NestedArray::getValue($form, $form_parents);

    return $form;
  }

  /**
   * Element validate callback.
   */
  public static function validatePluginConfiguration($element, FormStateInterface &$form_state, $form) {
    $plugin_id_parents = $element['#parents'];
    $plugin_id_parents[] = 'plugin_id';
    $selected_plugin_id = $form_state->getValue($plugin_id_parents);
    if ($selected_plugin_id) {
      $plugin = static::getPluginManager()->createInstance($selected_plugin_id);
      if ($plugin instanceof PluginFormInterface) {
        $plugin->validateConfigurationForm($element['container']['plugin_configuration'], SubformState::createForSubform($element['container']['plugin_configuration'], $form_state->getCompleteForm(), $form_state));
      }
    }
  }

  /**
   * Gets the plugin manager.
   *
   * @return mixed
   *   The plugin manager service for the plugin type.
   */
  protected static function getPluginManager() {
    return \Drupal::service('plugin.manager.computed_field');
  }

}
