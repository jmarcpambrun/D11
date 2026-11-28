<?php

declare(strict_types=1);

namespace Drupal\ai_api_explorer;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Plugin\PluginBase;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerTrait;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\ai\AiProviderInterface;
use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\Element\AiProviderConfiguration;
use Drupal\ai\OperationType\GenericType\AudioFile;
use Drupal\ai\OperationType\GenericType\FileBaseInterface;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Drupal\ai\Plugin\ProviderProxy;
use Drupal\ai\Service\AiProviderFormHelper;
use Drupal\ai_api_explorer\Element\ExplorerFile;
use Drupal\ai_api_explorer\Entity\ExplorerRunInterface;
use Drupal\ai_api_explorer\Entity\ExplorerRunStatus;
use Drupal\file\FileInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Base class for ai_api_explorer plugins.
 */
abstract class AiApiExplorerPluginBase extends PluginBase implements AiApiExplorerInterface, ContainerFactoryPluginInterface, TrustedCallbackInterface {

  use MessengerTrait;
  use StringTranslationTrait;

  /**
   * The form state key that holds the input read from an imported file.
   */
  protected const IMPORT_KEY = 'aie_import';

  /**
   * The name of the field the JSON is pasted into.
   */
  protected const IMPORT_FIELD = 'explorer_import';

  /**
   * The name of the checkbox that takes the provider from the file.
   */
  protected const IMPORT_SETTINGS_FIELD = 'explorer_import_settings';

  /**
   * The name of the button that submits the import dialog.
   */
  protected const IMPORT_BUTTON = 'aie_explorer_import';

  /**
   * The name of the archive field of the import dialog.
   */
  protected const IMPORT_ARCHIVE_FIELD = 'explorer_import_archive';

  /**
   * The start of the name of the Export button of a run.
   *
   * The UUID of the run follows it, so every card has its own button.
   */
  protected const EXPORT_ARCHIVE_BUTTON = 'aie_explorer_export_archive';

  /**
   * The run manager, set by the plugin manager.
   */
  protected ?ExplorerRunManager $runManager = NULL;

  /**
   * The date formatter, set by the plugin manager.
   */
  protected ?DateFormatterInterface $dateFormatter = NULL;

  /**
   * The time service, set by the plugin manager.
   */
  protected ?TimeInterface $time = NULL;

  /**
   * Sets the services every explorer shares.
   *
   * The plugin manager calls this after creating an explorer, so explorers
   * that override create() keep working.
   *
   * @param \Drupal\ai_api_explorer\ExplorerRunManager $run_manager
   *   The run manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   *
   * @internal
   */
  public function setExplorerServices(ExplorerRunManager $run_manager, DateFormatterInterface $date_formatter, TimeInterface $time): void {
    $this->runManager = $run_manager;
    $this->dateFormatter = $date_formatter;
    $this->time = $time;
  }

  /**
   * Constructs the base plugin.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\ai\Service\AiProviderFormHelper $aiProviderHelper
   *   The AI Provider Helper.
   * @param \Drupal\ai_api_explorer\ExplorerHelper $explorerHelper
   *   The Explorer helper.
   * @param \Drupal\ai\AiProviderPluginManager $providerManager
   *   The Provider Manager.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected RequestStack $requestStack, protected AiProviderFormHelper $aiProviderHelper, protected ExplorerHelper $explorerHelper, protected AiProviderPluginManager $providerManager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('request_stack'),
      $container->get('ai.form_helper'),
      $container->get('ai_api_explorer.helper'),
      $container->get('ai.provider'),
    );
    $instance->setMessenger($container->get('messenger'));
    return $instance;
  }

  /**
   * Gets the request object.
   *
   * @return \Symfony\Component\HttpFoundation\Request
   *   The request object.
   */
  protected function getRequest(): Request {
    return $this->requestStack->getCurrentRequest();
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): TranslatableMarkup {
    return $this->pluginDefinition['title'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->pluginDefinition['description'];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    // Cast the label to a string since it is a TranslatableMarkup object.
    return (string) $this->pluginDefinition['title'];
  }

  /**
   * {@inheritDoc}
   */
  public function isActive(): bool {
    // Active when every declared operation type has a usable provider.
    foreach ($this->getOperationTypes() as $operation_type) {
      if (!$this->providerManager->hasProvidersForOperationType($operation_type)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Returns the AI operation types the explorer calls.
   *
   * @return string[]
   *   Operation type IDs, from the plugin attribute.
   */
  public function getOperationTypes(): array {
    return $this->pluginDefinition['operation_types'] ?? [];
  }

  /**
   * Returns what the explorers list says is behind this explorer.
   *
   * @return string|null
   *   A short text, or NULL to list the providers of its operation types.
   */
  public function getHubSummary(): ?string {
    return NULL;
  }

  /**
   * Returns another explorer that covers part of the need, if any.
   *
   * Shown on the set up page when this explorer has no provider.
   *
   * @return array|null
   *   An array with the explorer plugin ID and a text, or NULL.
   */
  protected function getSetupAlternative(): ?array {
    return NULL;
  }

  /**
   * Builds the page shown instead of the form when no provider is set up.
   *
   * @param array $form
   *   The form.
   * @param \Throwable|null $error
   *   The error a provider threw while checking, if any.
   *
   * @return array
   *   The form with the explanation instead of the inputs.
   */
  public function buildSetupNeeded(array $form, ?\Throwable $error = NULL): array {
    $form['#theme'] = 'ai_api_explorer_setup';
    $form['#attached']['library'][] = 'ai_api_explorer/explorer_ui';
    $operations = [];
    $supporting = [];
    $installed = [];
    foreach ($this->getOperationTypes() as $operation_type) {
      $definition = $this->providerManager->getOperationType($operation_type);
      $operations[] = $definition['label'] ?? $operation_type;
      try {
        foreach ($this->providerManager->getProvidersForOperationType($operation_type, FALSE) as $id => $provider) {
          $supporting[$id] = (string) ($provider['label'] ?? $id);
        }
      }
      catch (\Throwable $exception) {
        $error ??= $exception;
      }
    }
    foreach ($this->providerManager->getDefinitions() as $id => $provider) {
      $installed[$id] = (string) ($provider['label'] ?? $id);
    }
    $form['#aie_description'] = $this->getDescription();
    if ($error) {
      $form['#aie_notice'] = ExplorerUi::notice($this->t('A provider failed while checking'), $error->getMessage(), 'error');
    }
    if (!$operations) {
      // The explorer declares no operation type, so what it lacks is not an
      // AI provider: the Vector DB explorer, for example, needs a search
      // index. Provider steps would point the wrong way.
      $form['#aie_title'] = $this->t('@explorer is not available on this site', ['@explorer' => $this->label()]);
      $form['#aie_status'] = $this->t('This explorer does not run on an AI provider, so it needs something else that this site does not have yet.');
      $form['#aie_steps'] = [];
      return $this->addSetupAlternative($form);
    }
    $operation = implode(', ', $operations);

    $form['#aie_title'] = $this->t('Set up a provider for @operation', ['@operation' => $operation]);
    if ($supporting) {
      $form['#aie_status'] = $this->formatPlural(count($supporting), '@providers can do @operation but is not set up yet.', '@providers can do @operation but are not set up yet.', [
        '@providers' => implode(', ', $supporting),
        '@operation' => $operation,
      ]);
    }
    elseif ($installed) {
      $form['#aie_status'] = $this->formatPlural(count($installed), 'The installed provider, @providers, does not offer @operation.', 'None of the @count installed providers offer @operation: @providers.', [
        '@providers' => implode(', ', $installed),
        '@operation' => $operation,
      ]);
    }
    else {
      $form['#aie_status'] = $this->t('No AI provider is installed yet.');
    }
    $settings_url = Url::fromRoute('ai.settings_form');
    $form['#aie_steps'] = [
      [
        'title' => $this->t('Find a provider that offers @operation', ['@operation' => $operation]),
        'text' => $this->t('The provider list shows which provider supports which operation.'),
        'link' => [
          '#type' => 'link',
          '#title' => $this->t('See the providers'),
          '#url' => Url::fromUri('https://project.pages.drupalcode.org/ai/latest/providers/matris/'),
        ],
      ],
      [
        'title' => $this->t('Install it and add its API key'),
        'text' => $supporting ? $this->t('Set up @providers on the providers page.', ['@providers' => implode(', ', $supporting)]) : $this->t('Install the provider module, then add its key on the providers page.'),
        'link' => [
          '#type' => 'link',
          '#title' => $this->t('Open the providers'),
          '#url' => Url::fromRoute('ai.admin_providers'),
          '#access' => Url::fromRoute('ai.admin_providers')->access(),
        ],
      ],
      [
        'title' => $this->t('Choose a default model'),
        'text' => $this->t('Explorers start with the default model of each operation.'),
        'link' => [
          '#type' => 'link',
          '#title' => $this->t('Open the AI settings'),
          '#url' => $settings_url,
          '#access' => $settings_url->access(),
        ],
      ],
    ];
    return $this->addSetupAlternative($form);
  }

  /**
   * Adds the other explorer the setup page points to, if there is one.
   *
   * @param array $form
   *   The setup page.
   *
   * @return array
   *   The setup page with the alternative.
   */
  protected function addSetupAlternative(array $form): array {
    if ($alternative = $this->getSetupAlternative()) {
      $form['#aie_alternative'] = [
        'text' => $alternative['text'],
        'link' => [
          '#type' => 'link',
          '#title' => $alternative['link_text'] ?? $this->t('Open it'),
          '#url' => Url::fromRoute('ai_api_explorer.form.' . $alternative['explorer']),
        ],
      ];
    }
    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function hasAccess(AccountInterface $account): bool {
    if ($account->hasPermission('access ai prompt')) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * {@inheritDoc}
   */
  public function getAjaxResponseId(): string {
    return '::ajaxResponse';
  }

  /**
   * {@inheritDoc}
   */
  public function getCodeExampleTemplate(): array {
    return [
      '#type' => 'details',
      '#title' => $this->t('Code Example'),
      '#open' => FALSE,
      '#attributes' => [
        '#class' => [
          'ai-code-wrapper',
        ],
      ],
      'code' => [
        '#type' => 'html_tag',
        '#tag' => 'code',
        '#value' => '',
        '#attributes' => [
          'style' => 'display: block; white-space: pre-wrap; padding: 20px;',
        ],
      ],
    ];
  }

  /**
   * Builds the shared explorer layout.
   *
   * Explorers put their inputs in $form['setup'], the run button in
   * $form['setup']['actions'] and page actions in $form['intro']['actions'].
   * The results region gets the given ID, so the run button can replace it.
   * Form values stay flat: none of these containers set #tree.
   *
   * @param array $form
   *   The form.
   * @param string $results_id
   *   The HTML ID of the results region.
   *
   * @return array
   *   The form with the intro, setup and results regions.
   */
  protected function buildLayout(array $form, string $results_id): array {
    $form['#theme'] = 'ai_api_explorer_form';
    $form['#aie_explorer'] = $this->getPluginId();
    $form['#attached']['library'][] = 'ai_api_explorer/explorer_ui';
    // The explorer's own styles and scripts: the library named after the
    // plugin ID without its _generator or _explorer suffix. An explorer
    // without one loses nothing: the asset resolver skips unknown libraries.
    $form['#attached']['library'][] = 'ai_api_explorer/explorer.' . preg_replace('/_(generator|explorer)$/', '', $this->getPluginId());
    $form['intro'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-intro']],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->getDescription(),
        '#attributes' => ['class' => ['aie-intro__text']],
      ],
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aie-intro__actions']],
        'copy_php' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => Markup::create(ExplorerUi::icon('code', 16) . Html::escape((string) $this->t('Copy PHP'))),
          '#attributes' => [
            'type' => 'button',
            'class' => ['aie-btn'],
            'data-aie-copy-latest' => '',
            'title' => (string) $this->t('Copy the PHP of the newest run'),
          ],
          '#weight' => 100,
        ],
      ],
    ];
    if ($this->supportsImportExport()) {
      $form['intro']['actions']['import'] = $this->importButton() + ['#weight' => 10];
      $form['aie_import_dialog'] = $this->buildImportDialog($this->importIntro());
    }
    $form['setup'] = [
      '#theme' => 'ai_api_explorer_panel',
      '#attributes' => ['aria-label' => (string) $this->t('Set up')],
      'actions' => [
        '#type' => 'actions',
        '#weight' => 1000,
      ],
    ];
    $form['results'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => $results_id,
        'class' => ['aie-results'],
      ],
    ];
    return $form;
  }

  /**
   * Returns the provider configuration a run used.
   *
   * A run on the "Default" model uses the default configuration, whatever
   * the form showed.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   * @param string $key
   *   The key of the provider element value in the run input.
   *
   * @return array
   *   The configuration.
   */
  protected function runProviderConfiguration(ExplorerRunInterface $run, string $key = 'provider'): array {
    $value = $run->getInput()[$key] ?? [];
    if (!is_array($value) || !empty($value['use_default'])) {
      return [];
    }
    return static::filledConfiguration(is_array($value['config'] ?? NULL) ? $value['config'] : []);
  }

  /**
   * Returns the provider settings that were set.
   *
   * An optional setting left at "Select an option" comes as an empty
   * string. Providers should use their own default then, not get ''.
   *
   * @param array $configuration
   *   The configuration of a provider element.
   *
   * @return array
   *   The configuration without empty values.
   */
  protected static function filledConfiguration(array $configuration): array {
    return array_filter($configuration, fn ($value) => $value !== '' && $value !== NULL);
  }

  /**
   * Builds the provider and model select for an operation type.
   *
   * @param string $operation_type
   *   The operation type, or a pseudo operation type.
   * @param array|null $default
   *   A stored value of the element, such as from a run being edited.
   * @param array $properties
   *   Other element properties, such as #title or #capabilities.
   *
   * @return array
   *   An ai_provider_configuration element.
   */
  protected function providerElement(string $operation_type, ?array $default = NULL, array $properties = []): array {
    return $properties + [
      '#type' => 'ai_provider_configuration',
      '#title' => $this->t('Model'),
      '#operation_type' => $operation_type,
      '#required' => TRUE,
      '#default_value' => $default ?: NULL,
    ];
  }

  /**
   * Returns provider element properties for settings the explorer shows.
   *
   * Some explorers show provider settings, such as the voice or the image
   * size, in fields of their own. Merge these properties into the
   * providerElement() properties: the provider configuration then leaves
   * out those keys, and when the model changes, the given elements are
   * rebuilt with it.
   *
   * @code
   * $form['setup']['provider'] = $this->providerElement('text_to_speech', $default, $this->ownedProviderSettings(
   *   ['voice', 'response_format'],
   *   [['setup', 'voice_settings']],
   * ));
   * @endcode
   *
   * @param string[] $keys
   *   The provider configuration keys the explorer shows itself.
   * @param array $refresh
   *   Array parents, in the complete form, of the elements to replace when
   *   the model changes. Each needs an ID in #id or #attributes.
   * @param callable|null $keys_callback
   *   A static callable, such as [static::class, 'ownedKeys'], that gets the
   *   provider ID and the model ID and returns more keys, for keys that
   *   depend on the model.
   *
   * @return array
   *   Properties of the provider element.
   */
  protected function ownedProviderSettings(array $keys, array $refresh = [], ?callable $keys_callback = NULL): array {
    return [
      '#process' => [
        [AiProviderConfiguration::class, 'processElement'],
        [self::class, 'processOwnedSettings'],
      ],
      '#aie_owned_keys' => $keys,
      '#aie_owned_keys_callback' => $keys_callback,
      '#aie_refresh' => $refresh,
    ];
  }

  /**
   * Hides the settings an explorer shows itself in a provider element.
   *
   * The #process callback of ownedProviderSettings().
   *
   * @param array $element
   *   The provider element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array $complete_form
   *   The complete form.
   *
   * @return array
   *   The provider element.
   */
  public static function processOwnedSettings(array &$element, FormStateInterface $form_state, array &$complete_form): array {
    if (isset($element['provider_model']['#ajax'])) {
      $element['provider_model']['#ajax']['callback'] = [self::class, 'ajaxOwnedSettings'];
    }
    if (isset($element['config'])) {
      static::hideOwnedSettings($element['config'], static::ownedKeys($element, $form_state));
    }
    return $element;
  }

  /**
   * Replaces the configuration and the explorer's own settings.
   *
   * The AJAX callback of the model select of ownedProviderSettings().
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The commands.
   */
  public static function ajaxOwnedSettings(array &$form, FormStateInterface $form_state): AjaxResponse {
    $parents = $form_state->getTriggeringElement()['#array_parents'];
    array_pop($parents);
    $element = NestedArray::getValue($form, $parents);
    $response = new AjaxResponse();
    if ($element['#advanced_config'] ?? TRUE) {
      $config = AiProviderConfiguration::ajaxCallback($form, $form_state);
      static::hideOwnedSettings($config, static::ownedKeys($element, $form_state));
      $response->addCommand(new ReplaceCommand('#' . $config['#id'], $config));
    }
    // The capability summary, when the element shows one.
    if (isset($element['capabilities']['#attributes']['id'])) {
      $response->addCommand(new ReplaceCommand('#' . $element['capabilities']['#attributes']['id'], $element['capabilities']));
    }
    foreach ($element['#aie_refresh'] ?? [] as $refresh_parents) {
      $refresh = NestedArray::getValue($form, $refresh_parents);
      $id = $refresh['#attributes']['id'] ?? $refresh['#id'] ?? NULL;
      if ($id) {
        $response->addCommand(new ReplaceCommand('#' . $id, $refresh));
      }
    }
    return $response;
  }

  /**
   * Returns the configuration keys an explorer shows itself.
   *
   * @param array $element
   *   The provider element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string[]
   *   The keys.
   */
  protected static function ownedKeys(array $element, FormStateInterface $form_state): array {
    $keys = $element['#aie_owned_keys'] ?? [];
    if (!empty($element['#aie_owned_keys_callback'])) {
      [$provider_id, $model_id] = static::selectedProviderModel($element, $form_state);
      $keys = array_merge($keys, (array) call_user_func($element['#aie_owned_keys_callback'], $provider_id, $model_id));
    }
    return array_values(array_filter($keys));
  }

  /**
   * Returns the provider and model a provider element shows.
   *
   * @param array $element
   *   The provider element, processed.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string[]
   *   The provider ID and the model ID; empty strings when none is chosen.
   */
  protected static function selectedProviderModel(array $element, FormStateInterface $form_state): array {
    $selected = NestedArray::getValue($form_state->getUserInput(), array_merge($element['#parents'], ['provider_model']));
    if (!is_string($selected)) {
      $default = $element['#default_value'] ?? NULL;
      $selected = is_array($default) && empty($default['use_default']) && !empty($default['provider']) && !empty($default['model'])
        ? $default['provider'] . '__' . $default['model']
        : AiProviderInterface::DEFAULT_MODEL_VALUE;
    }
    if ($selected === AiProviderInterface::DEFAULT_MODEL_VALUE) {
      $default = \Drupal::service('ai.provider')->getDefaultProviderForOperationType((string) ($element['#operation_type'] ?? ''));
      return [(string) ($default['provider_id'] ?? ''), (string) ($default['model_id'] ?? '')];
    }
    return substr_count($selected, '__') === 1 ? explode('__', $selected) : ['', ''];
  }

  /**
   * Hides configuration keys in the configuration of a provider element.
   *
   * @param array $config
   *   The configuration container of the provider element.
   * @param string[] $keys
   *   The keys to hide.
   */
  protected static function hideOwnedSettings(array &$config, array $keys): void {
    $visible = FALSE;
    foreach (Element::children($config) as $key) {
      if (in_array($key, $keys, TRUE)) {
        $config[$key]['#access'] = FALSE;
      }
      elseif (($config[$key]['#access'] ?? TRUE) !== FALSE) {
        $visible = TRUE;
      }
    }
    // Without other settings, an empty Configuration box would remain.
    if (!$visible && ($config['#type'] ?? '') === 'details') {
      $config['#type'] = 'container';
      $config['#attributes']['id'] = $config['#id'];
      unset($config['#title'], $config['#open']);
    }
  }

  /**
   * Resolves the value of a provider element to a provider and model.
   *
   * @param array $value
   *   The value of an ai_provider_configuration element.
   * @param string $operation_type
   *   The operation type, to resolve "Default".
   *
   * @return array
   *   The provider ID, the model ID and the configuration.
   *
   * @throws \InvalidArgumentException
   *   When no provider and model are selected.
   */
  protected function resolveProviderValue(array $value, string $operation_type): array {
    if (!empty($value['use_default'])) {
      $default = $this->providerManager->getDefaultProviderForOperationType($operation_type);
      $provider_id = (string) ($default['provider_id'] ?? '');
      $model_id = (string) ($default['model_id'] ?? '');
      $configuration = [];
    }
    else {
      $provider_id = (string) ($value['provider'] ?? '');
      $model_id = (string) ($value['model'] ?? '');
      $configuration = static::filledConfiguration(is_array($value['config'] ?? NULL) ? $value['config'] : []);
    }
    if ($provider_id === '' || $model_id === '') {
      // The run card shows this message to the user, so it is translated.
      $message = (string) $this->t('Choose a provider and model.');
      throw new \InvalidArgumentException($message);
    }
    return [$provider_id, $model_id, $configuration];
  }

  /**
   * Creates the provider selected in a provider element, configured.
   *
   * @param array $value
   *   The value of an ai_provider_configuration element.
   * @param string $operation_type
   *   The operation type, to resolve "Default".
   *
   * @return array
   *   The provider instance, the provider ID, the model ID and the
   *   configuration.
   */
  protected function createProviderFromValue(array $value, string $operation_type): array {
    [$provider_id, $model_id, $configuration] = $this->resolveProviderValue($value, $operation_type);
    $provider = $this->providerManager->createInstance($provider_id);
    if ($configuration) {
      $provider->setConfiguration($configuration);
    }
    return [$provider, $provider_id, $model_id, $configuration];
  }

  /**
   * Builds the button that runs the explorer.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The button label.
   * @param string $results_id
   *   The HTML ID of the results region the response replaces.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $running_label
   *   What the running card says while the request is in flight.
   *
   * @return array
   *   The submit button.
   */
  protected function runButton(string|TranslatableMarkup $label, string $results_id, string|TranslatableMarkup|null $running_label = NULL): array {
    return [
      '#type' => 'submit',
      '#value' => $label,
      '#button_type' => 'primary',
      '#name' => 'aie_run',
      '#ajax' => [
        'callback' => $this->getAjaxResponseId(),
        'wrapper' => $results_id,
        'progress' => ['type' => 'none'],
      ],
      '#attributes' => [
        'data-aie-run-submit' => '',
        'data-aie-run-label' => (string) ($running_label ?? $this->t('Running…')),
      ],
    ];
  }

  /**
   * Fills the results region with a header and run cards.
   *
   * @param array $results
   *   The results region from buildLayout().
   * @param array $cards
   *   Render arrays of run cards, newest first.
   * @param array $head_actions
   *   Render arrays of actions in the results header, such as Clear.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $empty_text
   *   What the empty state says before the first run.
   *
   * @return array
   *   The results region.
   */
  protected function fillResults(array $results, array $cards, array $head_actions = [], string|TranslatableMarkup|null $empty_text = NULL): array {
    $count = count($cards);
    // The phone Results tab shows the count too.
    $results['#attributes']['data-aie-run-count'] = $count;
    $results['head'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-results__head']],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Results'),
        '#attributes' => ['class' => ['aie-results__title']],
      ],
      'count' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => $this->formatPlural($count, '1 run', '@count runs'),
        '#attributes' => ['class' => ['aie-chip']],
        '#access' => $count > 0,
      ],
      'spacer' => [
        '#markup' => '<span class="aie-grow"></span>',
      ],
      'actions' => $head_actions,
    ];
    $results['runs'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['aie-runs'],
        'data-aie-runs' => '',
      ],
    ] + $cards;
    if (!$count) {
      $results['runs']['empty'] = [
        '#type' => 'container',
        '#attributes' => ['data-aie-runs-empty' => ''],
        'state' => ExplorerUi::emptyState($this->t('No runs yet'), $empty_text ?? $this->t('Set up the request and run it. Results show up here.')),
      ];
    }
    return $results;
  }

  /**
   * {@inheritDoc}
   */
  public function getFormTemplate(array $form, string $ajax_id, string $layout = 'two_columns'): array {
    // The explorers of this module use buildLayout(); the styling of this
    // older layout only loads for explorers that still use it.
    $form['#attached']['library'][] = 'ai_api_explorer/explorer';
    $form['left'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          ($layout == 'two_columns') ? 'ai-left-side' : 'ai-three-info',
        ],
      ],
    ];

    if ($layout !== 'two_columns') {
      $form['middle'] = [
        '#type' => 'container',
        '#attributes' => [
          'id' => $ajax_id,
          'class' => [
            'ai-three-middle',
          ],
        ],
      ];
    }

    $form['right'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          ($layout == 'two_columns') ? 'ai-right-side' : 'ai-three-info',
        ],
      ],
    ];

    if ($layout == 'two_columns') {
      $form['right']['#attributes']['id'] = $ajax_id;
      $response_element = &$form['right'];
    }
    else {
      $response_element = &$form['middle'];
    }

    $response_element['response'] = [
      '#type' => 'inline_template',
      '#template' => '{{ ai_response }}',
      '#weight' => 1000,
      '#context' => [
        'ai_response' => [
          'heading' => [
            '#type' => 'html_tag',
            '#tag' => 'h2',
            '#value' => $this->t('Response will appear here.'),
          ],
        ],
      ],
    ];

    $form['markup_end'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'ai-break',
        ],
      ],
      '#weight' => 1001,
    ];

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function generateFile(string $type = 'audio'): FileBaseInterface|null {
    $return = NULL;

    $files = $this->getRequest()->files->all();
    if ($file = reset($files)) {

      if ($type == 'audio') {
        $file = (array_key_exists('file', $file)) ? $file['file'] : NULL;
      }
      else {
        $file = (array_key_exists($type, $file)) ? $file[$type] : NULL;
      }

      if ($file) {
        $mime_type = $file->getMimeType();
        $raw_file = file_get_contents($file->getPathname());
        $file_name = $file->getClientOriginalName();

        // If mimetype is application/octet-stream, we need to guess the type.
        if ($mime_type == 'application/octet-stream') {
          // Get the file extension from the filename.
          $extension = pathinfo($file_name, PATHINFO_EXTENSION);
          // Guess the mime type based on the extension.
          $mime_type = match ($extension) {
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg' => 'audio/ogg',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
          };
        }

        if ($type == 'audio') {
          $return = new AudioFile($raw_file, $mime_type, $file_name);
        }
        elseif ($type == 'image') {
          $return = new ImageFile($raw_file, $mime_type, $file_name);
        }
      }
    }

    return $return;
  }

  /**
   * {@inheritDoc}
   */
  public function addProviderCodeExample(AiProviderInterface|ProviderProxy $provider):string {
    // HTML with line breaks: the values are escaped, as they come from the
    // form.
    $code = '$config = [<br>';
    foreach ($provider->getConfiguration() as $key => $value) {
      $key = Html::escape((string) $key);
      if (is_string($value)) {
        $code .= '&nbsp;&nbsp;"' . $key . '" => "' . Html::escape($value) . '",<br>';
      }
      elseif (is_array($value)) {
        $code .= '&nbsp;&nbsp;"' . $key . '" => ' . Html::escape(var_export($value, TRUE)) . ',<br>';
      }
      else {
        $code .= '&nbsp;&nbsp;"' . $key . '" => ' . Html::escape((string) $value) . ',<br>';
      }
    }
    $code .= '];<br><br>';

    return $code;
  }

  /**
   * {@inheritDoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->isClearRequest($form_state)) {
      $this->runManager()->clear($this->getPluginId(), $form_state);
      $form_state->setRebuild();
    }
    if ($this->supportsImportExport() && $this->isImportRequest($form_state)) {
      $this->importRun($form_state);
    }
    $uuid = $this->supportsArchiveExport() ? $this->archiveExportRequest($form_state) : NULL;
    if ($uuid !== NULL) {
      $this->exportArchiveResponse($form_state, $uuid);
    }
  }

  /**
   * Returns the run manager.
   */
  protected function runManager(): ExplorerRunManager {
    if (!$this->runManager) {
      throw new \LogicException('Create explorers with the plugin.manager.ai_api_explorer service.');
    }
    return $this->runManager;
  }

  /**
   * Whether the run button was pressed.
   *
   * An Export is never a run, even when the form took the run button for it
   * because it could not find the Export that was pressed.
   */
  protected function isRunRequest(FormStateInterface $form_state): bool {
    if (($form_state->getTriggeringElement()['#name'] ?? '') !== 'aie_run') {
      return FALSE;
    }
    return !$this->supportsArchiveExport() || $this->archiveExportRequest($form_state) === NULL;
  }

  /**
   * Whether the Clear button of the results was pressed.
   */
  protected function isClearRequest(FormStateInterface $form_state): bool {
    return ($form_state->getTriggeringElement()['#name'] ?? '') === 'aie_clear';
  }

  /**
   * Runs an operation and keeps the result as a run.
   *
   * Call it from submitForm(), not from the AJAX callback, so a run kept in
   * the form state while history is off survives the rebuild.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array $values
   *   Run field values known before the call: label, provider, model, input,
   *   source and files. Input files go in files here, so a failed run keeps
   *   them for Edit and Retry too.
   * @param callable $operation
   *   Gets the run and returns an array with any of output, usage, files
   *   (file entities), provider, model and label. Exceptions mark the run
   *   as failed with their message.
   *
   * @return \Drupal\ai_api_explorer\Entity\ExplorerRunInterface
   *   The finished run.
   */
  protected function executeRun(FormStateInterface $form_state, array $values, callable $operation): ExplorerRunInterface {
    $run = $this->runManager()->create($this->getPluginId(), $values);
    $start = hrtime(TRUE);
    try {
      $result = $operation($run) ?? [];
      foreach (['output', 'usage', 'provider', 'model', 'label'] as $key) {
        if (isset($result[$key])) {
          $run->set($key, $result[$key]);
        }
      }
      // Results come first, so recent files list them before the inputs.
      if (!empty($result['files'])) {
        $files = array_map(fn ($file) => ['target_id' => $file->id()], array_values($result['files']));
        $run->set('files', array_merge($files, $run->get('files')->getValue()));
      }
      $run->setStatus(ExplorerRunStatus::Success);
    }
    catch (\Throwable $exception) {
      $run->setStatus(ExplorerRunStatus::Error);
      $run->set('error', $exception->getMessage() ?: get_class($exception));
    }
    $run->set('duration', (int) round((hrtime(TRUE) - $start) / 1000000));
    $form_state->setRebuild();
    $this->runManager()->record($run, $form_state);
    return $run;
  }

  /**
   * Fills the results region with the current user's runs.
   *
   * @param array $results
   *   The results region from buildLayout().
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $empty_text
   *   What the empty state says before the first run.
   *
   * @return array
   *   The results region.
   */
  protected function buildRunResults(array $results, FormStateInterface $form_state, string|TranslatableMarkup|null $empty_text = NULL): array {
    $runs = $this->runManager()->getRuns($this->getPluginId(), $form_state);
    $cards = [];
    foreach ($runs as $run) {
      $cards['run_' . $run->uuid()] = $this->buildRunCard($run);
    }
    $actions = [];
    if ($runs) {
      $actions['clear'] = [
        '#type' => 'submit',
        '#value' => $this->t('Clear'),
        '#name' => 'aie_clear',
        '#limit_validation_errors' => [],
        '#submit' => ['::submitForm'],
        '#ajax' => [
          'callback' => $this->getAjaxResponseId(),
          'wrapper' => $results['#attributes']['id'],
        ],
        '#attributes' => ['class' => ['button--small']],
      ];
    }
    $results = $this->fillResults($results, $cards, $actions, $empty_text);
    $results['note'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => Markup::create(ExplorerUi::icon('history', 14) . Html::escape((string) ($this->runManager()->isEnabled()
        ? $this->t('Runs stay until you clear them.')
        : $this->t('History is off: runs are kept until you leave this page.')))),
      '#attributes' => ['class' => ['aie-note']],
      '#weight' => 100,
    ];
    if ($form_state->hasAnyErrors()) {
      $results['messages'] = [
        '#type' => 'status_messages',
        '#weight' => -100,
      ];
    }
    return $results;
  }

  /**
   * Builds the card of one run.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   The render array.
   */
  protected function buildRunCard(ExplorerRunInterface $run): array {
    $failed = $run->getStatus() === ExplorerRunStatus::Error;
    $code = $failed ? NULL : $this->buildRunCode($run);
    $card = ExplorerUi::run([
      'id' => 'aie-run-' . $run->uuid(),
      'badge' => $this->runBadge($run),
      'title' => $this->runTitle($run),
      'meta' => $this->runMeta($run),
      'time' => $this->formatRunTime($run),
      'status' => $failed ? 'error' : 'ok',
      'status_label' => $failed ? $this->t('Failed') : NULL,
      'actions' => $this->runActions($run),
      'content' => $failed ? [] : $this->buildRunOutput($run),
      'error' => $failed ? [
        'title' => $this->t('The request failed.'),
        'message' => $run->getError(),
        'actions' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => Markup::create(ExplorerUi::icon('retry', 14) . Html::escape((string) $this->t('Retry'))),
          '#attributes' => [
            'type' => 'button',
            'class' => ['aie-btn', 'aie-btn--sm'],
            'data-aie-rerun' => '',
          ],
        ],
      ] : NULL,
      'code' => $code !== NULL ? ExplorerUi::code($code) : NULL,
    ]);
    // The card is themed, so its actions variable is only ever markup. A
    // submit button has to be a child of the element instead, or the form
    // API never registers it and pressing it does nothing. The pre render
    // puts it back among the other buttons for the template.
    $buttons = $this->runFormActions($run);
    if ($buttons) {
      $card += $buttons;
      $card['#aie_form_actions'] = array_keys($buttons);
      $card['#pre_render'][] = [static::class, 'moveRunFormActions'];
    }
    return $card;
  }

  /**
   * Returns the buttons of a run card that submit the form.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   Form elements keyed by name.
   */
  protected function runFormActions(ExplorerRunInterface $run): array {
    return $this->supportsArchiveExport() ? $this->exportArchiveAction($run) : [];
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['moveRunFormActions'];
  }

  /**
   * Moves the submit buttons of a card into the actions the template shows.
   *
   * @param array $element
   *   The card.
   *
   * @return array
   *   The card, with the buttons among its actions.
   */
  public static function moveRunFormActions(array $element): array {
    foreach ($element['#aie_form_actions'] ?? [] as $key) {
      if (isset($element[$key])) {
        $element['#actions'] = [$key => $element[$key]] + ($element['#actions'] ?? []);
        unset($element[$key]);
      }
    }
    return $element;
  }

  /**
   * Builds the output of a successful run. Explorers override this.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   The render array.
   */
  protected function buildRunOutput(ExplorerRunInterface $run): array {
    return [];
  }

  /**
   * Returns the PHP that reproduces a run, or NULL for none.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return string|null
   *   The code.
   */
  protected function buildRunCode(ExplorerRunInterface $run): ?string {
    return NULL;
  }

  /**
   * Returns the title of a run card, such as the prompt.
   *
   * @return string|\Drupal\Core\StringTranslation\TranslatableMarkup|array|null
   *   Text, which is escaped, or a render array.
   */
  protected function runTitle(ExplorerRunInterface $run): string|TranslatableMarkup|array|null {
    return $run->label() ?: NULL;
  }

  /**
   * Returns the badge of a run card, such as the task.
   */
  protected function runBadge(ExplorerRunInterface $run): string|TranslatableMarkup|null {
    return NULL;
  }

  /**
   * Returns short facts about a run: model, duration and token usage.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   Strings shown as chips.
   */
  protected function runMeta(ExplorerRunInterface $run): array {
    $meta = [];
    if ($model = $this->modelLabel($run->getProvider(), $run->getModel())) {
      $meta[] = $model;
    }
    if ($run->getDuration() !== NULL) {
      $meta[] = ExplorerUi::duration($run->getDuration());
    }
    $usage = $run->getUsage();
    if (isset($usage['input'], $usage['output'])) {
      $meta[] = (string) $this->t('@in in · @out out', ['@in' => $usage['input'], '@out' => $usage['output']]);
    }
    return $meta;
  }

  /**
   * Returns the label of a provider and model, such as "OpenAI · gpt-5.4".
   *
   * @param string $provider_id
   *   The provider ID.
   * @param string $model_id
   *   The model ID.
   *
   * @return string
   *   The label, or an empty string.
   */
  protected function modelLabel(string $provider_id, string $model_id): string {
    if ($provider_id === '') {
      return $model_id;
    }
    $definition = $this->providerManager->getDefinition($provider_id, FALSE);
    $provider = $definition ? (string) ($definition['label'] ?? $provider_id) : $provider_id;
    return $model_id === '' ? $provider : $provider . ' · ' . $model_id;
  }

  /**
   * Returns the buttons of a run card.
   *
   * Stored runs can be edited and run again, and deleted.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   Render arrays.
   */
  protected function runActions(ExplorerRunInterface $run): array {
    // Export JSON comes first and is offered for an unsaved run too: with
    // run history off, which is the default, a run is never saved, and the
    // export works all the same. Edit and Delete do need a saved run.
    $actions = $this->supportsJsonExport() ? $this->exportRunAction($run) : [];
    if ($run->isNew()) {
      return $actions;
    }
    $actions['edit'] = [
      '#type' => 'link',
      '#title' => ExplorerUi::icon('edit', 15),
      '#url' => Url::fromRoute('<current>', [], ['query' => ['run' => $run->uuid()]]),
      '#attributes' => [
        'class' => ['aie-icon-btn'],
        'aria-label' => (string) $this->t('Edit and run again'),
        'title' => (string) $this->t('Edit and run again'),
      ],
    ];
    // A link element, so the CSRF token placeholder is replaced also when
    // the card is rendered in an AJAX response.
    $actions['delete'] = [
      '#type' => 'link',
      '#title' => ExplorerUi::icon('trash', 15),
      '#url' => Url::fromRoute('ai_api_explorer.run_delete', ['ai_api_explorer_run' => $run->id()]),
      '#attributes' => [
        'class' => ['aie-icon-btn', 'use-ajax'],
        'aria-label' => (string) $this->t('Delete this run'),
        'title' => (string) $this->t('Delete this run'),
      ],
      '#attached' => ['library' => ['core/drupal.ajax']],
    ];
    return $actions;
  }

  /**
   * Returns whether this explorer offers Export JSON and Import JSON.
   *
   * A whole run of these explorers is text or numbers, so plain JSON holds
   * it. The explorers that take or return images, audio or video need an
   * archive instead; see issue #3586881.
   *
   * @return bool
   *   TRUE when the explorer exports and imports JSON.
   */
  protected function supportsJsonExport(): bool {
    return FALSE;
  }

  /**
   * Returns whether this explorer offers Export and Import as a .tar.gz.
   *
   * These explorers take or return images, audio or video. Plain JSON cannot
   * hold those, so a run travels as an archive of run.json and its files.
   *
   * @return bool
   *   TRUE when the explorer exports and imports an archive.
   */
  protected function supportsArchiveExport(): bool {
    return FALSE;
  }

  /**
   * Returns whether this explorer offers Export and Import at all.
   *
   * @return bool
   *   TRUE when either the JSON export or the archive is offered.
   */
  protected function supportsImportExport(): bool {
    return $this->supportsJsonExport() || $this->supportsArchiveExport();
  }

  /**
   * Returns the input keys that hold a file ID, with the kind of file.
   *
   * The key says where the file ID sits in the input of a run, with a dot
   * between the steps when it sits in a nested array. The value is the media
   * type, image, audio or video, which decides what an import takes.
   *
   * @return array
   *   Media types keyed by their place in the input.
   */
  protected function archiveFileKeys(): array {
    return [];
  }

  /**
   * Returns the extensions an import accepts for a kind of file.
   *
   * The same list the input picker offers, so an archive cannot carry a file
   * that could not have been uploaded in the first place.
   *
   * @param string $media_type
   *   The media type: image, audio or video.
   *
   * @return string
   *   The extensions, separated by spaces.
   */
  protected function archiveExtensions(string $media_type): string {
    foreach ((array) ($this->pluginDefinition['operation_types'] ?? []) as $operation) {
      if (isset(ExplorerFile::OPERATION_EXTENSIONS[$operation][$media_type])) {
        return ExplorerFile::OPERATION_EXTENSIONS[$operation][$media_type];
      }
    }
    return ExplorerFile::EXTENSIONS[$media_type] ?? '';
  }

  /**
   * Builds the archive of a run.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run to export.
   *
   * @return array
   *   What run.json holds, and the contents of the files keyed by their path
   *   in the archive.
   */
  protected function buildArchive(ExplorerRunInterface $run): array {
    $input = $run->getInput();
    $provider = is_array($input['provider'] ?? NULL) ? $input['provider'] : NULL;
    unset($input['provider']);
    $files = [];
    $input = $this->exportArchiveInput($run, $input, $files);
    foreach (array_values($this->archiveOutputFiles($run)) as $index => $file) {
      $contents = self::fileContents($file);
      if ($contents !== NULL) {
        $files[ExplorerRunArchive::OUTPUT_DIRECTORY . $index . '-' . self::archiveFileName($file)] = $contents;
      }
    }
    return [$this->exportEnvelope($run, $input, $provider), $files];
  }

  /**
   * Puts the input files in the archive and names them in the input.
   *
   * A file ID means nothing on another site, so it is replaced by the path
   * of the file in the archive, its name and its MIME type. An explorer that
   * has to shape its input further overrides this.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run being exported.
   * @param array $input
   *   The stored input, without the provider.
   * @param array $files
   *   The files of the archive so far, keyed by path. Files are added here.
   *
   * @return array
   *   The input as run.json holds it.
   */
  protected function exportArchiveInput(ExplorerRunInterface $run, array $input, array &$files): array {
    $run_files = [];
    foreach ($run->getFiles() as $file) {
      $run_files[(int) $file->id()] = $file;
    }
    $index = 0;
    foreach ($this->archiveFileKeys() as $key => $media_type) {
      $path = explode('.', $key);
      $file = $run_files[(int) (NestedArray::getValue($input, $path) ?? 0)] ?? NULL;
      $contents = $file instanceof FileInterface ? self::fileContents($file) : NULL;
      if ($contents === NULL) {
        // A file that is gone leaves no trace in the export, so an import
        // simply has nothing to put in that field.
        NestedArray::unsetValue($input, $path);
        continue;
      }
      $in_archive = ExplorerRunArchive::INPUT_DIRECTORY . $index++ . '-' . self::archiveFileName($file);
      $files[$in_archive] = $contents;
      NestedArray::setValue($input, $path, [
        'path' => $in_archive,
        'filename' => (string) $file->getFilename(),
        'mime_type' => (string) $file->getMimeType(),
      ]);
    }
    return $input;
  }

  /**
   * Returns the files a run got back from the provider.
   *
   * Every file of the run that is not one of its inputs.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   The files.
   */
  protected function archiveOutputFiles(ExplorerRunInterface $run): array {
    $input = $run->getInput();
    $used = [];
    foreach (array_keys($this->archiveFileKeys()) as $key) {
      $fid = (int) (NestedArray::getValue($input, explode('.', $key)) ?? 0);
      if ($fid !== 0) {
        $used[$fid] = TRUE;
      }
    }
    return array_filter($run->getFiles(), fn (FileInterface $file): bool => !isset($used[(int) $file->id()]));
  }

  /**
   * Reads a file, or returns NULL when it cannot be read.
   *
   * @param \Drupal\file\FileInterface $file
   *   The file.
   *
   * @return string|null
   *   The contents, or NULL.
   *
   * @throws \Drupal\ai_api_explorer\ExplorerRunArchiveTooLargeException
   *   When the file is larger than an import reads.
   */
  protected static function fileContents(FileInterface $file): ?string {
    if ((int) $file->getSize() > ExplorerRunArchive::MAX_BYTES) {
      throw ExplorerRunArchive::fileTooLarge((string) $file->getFilename());
    }
    $contents = @file_get_contents($file->getFileUri());
    return is_string($contents) ? $contents : NULL;
  }

  /**
   * Returns the name a file gets inside the archive.
   *
   * @param \Drupal\file\FileInterface $file
   *   The file.
   *
   * @return string
   *   A short name with nothing in it but letters, digits, dot, dash and
   *   underscore, so the path in the archive stays simple everywhere.
   */
  protected static function archiveFileName(FileInterface $file): string {
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $file->getFilename()) ?? '';
    return trim(substr($name, 0, 80), '-.') ?: 'file';
  }

  /**
   * Returns the format name this explorer writes and accepts.
   *
   * @return string
   *   The format name, such as ai_api_explorer_rerank.
   */
  protected function exportFormat(): string {
    return ExplorerRunExport::format($this->getPluginId());
  }

  /**
   * Builds the export of a run, which Import JSON reads back.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run to export.
   *
   * @return array
   *   The export, ready to be written as JSON.
   */
  protected function exportRun(ExplorerRunInterface $run): array {
    $input = $run->getInput();
    $provider = is_array($input['provider'] ?? NULL) ? $input['provider'] : NULL;
    unset($input['provider']);
    return $this->exportEnvelope($run, $this->exportInput($run, $input), $provider);
  }

  /**
   * Wraps an input in what every export writes around it.
   *
   * The JSON export and the archive write the same run.json, so they share
   * this. Only the way the files inside the input are named differs.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run being exported.
   * @param array $input
   *   The input, already shaped for the file.
   * @param array|null $provider
   *   The provider settings of the run, or NULL when it has none.
   *
   * @return array
   *   The export.
   */
  private function exportEnvelope(ExplorerRunInterface $run, array $input, ?array $provider): array {
    $export = [
      'format' => $this->exportFormat(),
      'version' => ExplorerRunExport::VERSION,
      'title' => (string) $run->label(),
      'input' => $input,
    ];
    if ($provider !== NULL) {
      $export['settings']['provider'] = $provider;
    }
    if ($run->getStatus() === ExplorerRunStatus::Success && $run->getOutput()) {
      $export['response'] = $run->getOutput();
    }
    return $export;
  }

  /**
   * Shapes the input of a run for the export.
   *
   * The provider is taken out before this runs, as it is exported under the
   * settings. Explorers that keep something in the input which only means
   * something on this site, such as a file ID, drop it here.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run being exported.
   * @param array $input
   *   The stored input, without the provider.
   *
   * @return array
   *   The input as the file holds it.
   */
  protected function exportInput(ExplorerRunInterface $run, array $input): array {
    return $input;
  }

  /**
   * Builds the Export JSON action of a run card.
   *
   * Explorers add this beside parent::runActions(), which returns nothing
   * for a run that was never saved: without run history a run stays unsaved,
   * and the export works all the same.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run to export.
   *
   * @return array
   *   The action, or an empty array when there is nothing to export.
   */
  protected function exportRunAction(ExplorerRunInterface $run): array {
    if (!$run->getInput()) {
      return [];
    }
    $name = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $run->label())) ?: $this->getPluginId();
    return [
      'export' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => ExplorerUi::icon('download', 15),
        '#attributes' => [
          'type' => 'button',
          'class' => ['aie-icon-btn'],
          'aria-label' => (string) $this->t('Export JSON'),
          'title' => (string) $this->t('Export JSON'),
          'data-aie-export' => Json::encode($this->exportRun($run)),
          'data-aie-export-name' => trim(substr($name, 0, 60), '-') . '.json',
        ],
        '#attached' => ['library' => ['ai_api_explorer/explorer.export']],
      ],
    ];
  }

  /**
   * Builds the Export button of a run card.
   *
   * It is a submit button rather than a link, because with run history off,
   * which is the default, the run is only in the form state and no URL can
   * reach it. Nothing is validated: an export does not need the form to be
   * filled in.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return array
   *   The button, or an empty array for a run with no input.
   */
  protected function exportArchiveAction(ExplorerRunInterface $run): array {
    if (!$run->getInput()) {
      return [];
    }
    return [
      'export_archive' => [
        '#type' => 'submit',
        '#value' => $this->t('Export'),
        '#name' => self::EXPORT_ARCHIVE_BUTTON . '__' . $run->uuid(),
        '#submit' => ['::submitForm'],
        '#limit_validation_errors' => [],
        '#attributes' => [
          'class' => ['aie-btn', 'aie-btn--sm', 'aie-btn--ghost'],
          'title' => (string) $this->t('Export this run and its files as a .tar.gz archive'),
        ],
      ],
    ];
  }

  /**
   * Returns the UUID of the run whose Export button was pressed.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string|null
   *   The UUID, or NULL when this is not an export.
   */
  protected function archiveExportRequest(FormStateInterface $form_state): ?string {
    $name = (string) ($form_state->getTriggeringElement()['#name'] ?? '');
    $prefix = self::EXPORT_ARCHIVE_BUTTON . '__';
    if (!str_starts_with($name, $prefix)) {
      // When the form has no button by the posted name, the form API takes
      // its first button, which is the run, so a stale form would send the
      // question again. The browser posts only the button that was pressed,
      // so its name in the input still says this was an export.
      $name = '';
      foreach (array_keys((array) $form_state->getUserInput()) as $key) {
        if (is_string($key) && str_starts_with($key, $prefix)) {
          $name = $key;
          break;
        }
      }
    }
    return $name !== '' ? substr($name, strlen($prefix)) : NULL;
  }

  /**
   * Answers an export with the archive as a download.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $uuid
   *   The UUID of the run to export.
   */
  protected function exportArchiveResponse(FormStateInterface $form_state, string $uuid): void {
    $run = NULL;
    foreach ($this->runManager()->getRuns($this->getPluginId(), $form_state, 100) as $candidate) {
      if ($candidate->uuid() === $uuid) {
        $run = $candidate;
        break;
      }
    }
    if (!$run instanceof ExplorerRunInterface) {
      $form_state->setRebuild();
      $this->messenger()->addError($this->t('That run is not there any more.'));
      return;
    }
    try {
      [$export, $files] = $this->buildArchive($run);
    }
    catch (ExplorerRunArchiveTooLargeException $exception) {
      $form_state->setRebuild();
      $this->messenger()->addError($exception->getMessage());
      return;
    }
    $path = $this->runManager()->temporaryPath('aie-export-');
    if ($path === NULL) {
      $form_state->setRebuild();
      $this->messenger()->addError($this->t('The archive could not be built.'));
      return;
    }
    try {
      ExplorerRunArchive::write($path, $export, $files);
    }
    catch (ExplorerRunArchiveTooLargeException $exception) {
      @unlink($path);
      $form_state->setRebuild();
      $this->messenger()->addError($exception->getMessage());
      return;
    }
    catch (\RuntimeException) {
      @unlink($path);
      $form_state->setRebuild();
      $this->messenger()->addError($this->t('The archive could not be built.'));
      return;
    }
    $response = new BinaryFileResponse($path);
    $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->exportArchiveName($run), $this->getPluginId() . '.' . ExplorerRunArchive::EXTENSION);
    $response->deleteFileAfterSend(TRUE);
    // The form builder removes a cached form once a submit is answered with
    // a response. The page stays open while the archive downloads, and
    // without run history its runs are only in that cached form, so the next
    // Export or run on the page needs it to still be there.
    $form_state->disableCache();
    $form_state->setResponse($response);
  }

  /**
   * Returns the name the exported archive is downloaded under.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return string
   *   The file name.
   */
  protected function exportArchiveName(ExplorerRunInterface $run): string {
    $name = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $run->label())) ?: $this->getPluginId();
    return (trim(substr($name, 0, 60), '-') ?: $this->getPluginId()) . '.' . ExplorerRunArchive::EXTENSION;
  }

  /**
   * Returns the ID of this explorer's import dialog.
   *
   * @return string
   *   The element ID.
   */
  protected function importDialogId(): string {
    return 'aie-import-' . Html::getId($this->getPluginId());
  }

  /**
   * Returns the title of the import, for the dialog and the button opening it.
   *
   * An explorer that imports files imports an archive, not JSON.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The title.
   */
  protected function importTitle(): TranslatableMarkup {
    return $this->supportsArchiveExport() ? $this->t('Import archive') : $this->t('Import JSON');
  }

  /**
   * Builds the button that opens the import dialog.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The label, or NULL for the title of the dialog it opens.
   *
   * @return array
   *   The button.
   */
  protected function importButton(string|TranslatableMarkup|null $label = NULL): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => Markup::create(ExplorerUi::icon('upload', 16) . Html::escape((string) ($label ?? $this->importTitle()))),
      '#attributes' => [
        'type' => 'button',
        'class' => ['aie-btn'],
        'data-aie-dialog-open' => $this->importDialogId(),
        'aria-haspopup' => 'dialog',
      ],
      '#attached' => ['library' => ['ai_api_explorer/explorer.export']],
    ];
  }

  /**
   * Returns what the import dialog says above the field.
   *
   * @return string|\Drupal\Core\StringTranslation\TranslatableMarkup|null
   *   The text, or NULL for the default.
   */
  protected function importIntro(): string|TranslatableMarkup|null {
    return NULL;
  }

  /**
   * Builds the dialog that takes a file or pasted JSON.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $intro
   *   What the dialog says above the field, or NULL for the default.
   *
   * @return array
   *   The dialog.
   */
  protected function buildImportDialog(string|TranslatableMarkup|null $intro = NULL): array {
    $id = $this->importDialogId();
    $archive = $this->supportsArchiveExport();
    $title = $this->importTitle();
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-import']],
      // Filtered markup would drop the dialog element.
      '#prefix' => Markup::create('<dialog id="' . Html::escape($id) . '" class="aie-dialog" aria-labelledby="' . Html::escape($id) . '-title">'),
      '#suffix' => Markup::create('</dialog>'),
      'head' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => Markup::create('<h2 id="' . Html::escape($id) . '-title">' . Html::escape((string) $title) . '</h2>'
          . '<button type="button" class="aie-icon-btn" data-aie-dialog-close aria-label="' . Html::escape((string) $this->t('Close')) . '">' . ExplorerUi::icon('close', 18) . '</button>'),
        '#attributes' => ['class' => ['aie-dialog__head']],
      ],
      'body' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aie-dialog__body']],
        'intro' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $intro ?? ($archive
            ? $this->t('Open a run from an archive made with Export.')
            : $this->t('Open a run from a file made with Export JSON, or paste the same JSON.')),
        ],
      ] + ($archive ? [
        self::IMPORT_ARCHIVE_FIELD => [
          '#type' => 'managed_file',
          '#title' => $this->t('Archive'),
          '#upload_location' => $this->runManager()->getImportDirectory(),
          '#upload_validators' => [
            'FileExtension' => ['extensions' => ExplorerRunArchive::EXTENSION],
            'FileSizeLimit' => ['fileLimit' => ExplorerRunArchive::MAX_BYTES],
          ],
          '#accept' => '.' . ExplorerRunArchive::EXTENSION,
          '#description' => $this->t('A .tar.gz archive of at most @size.', [
            '@size' => ByteSizeMarkup::create(ExplorerRunArchive::MAX_BYTES),
          ]),
        ],
      ] : [
        'file' => [
          '#type' => 'html_tag',
          '#tag' => 'label',
          '#value' => Markup::create('<span>' . Html::escape((string) $this->t('Choose a JSON file')) . '</span> <input type="file" accept=".json,application/json" data-aie-import-file>'),
          '#attributes' => ['class' => ['aie-import__file']],
        ],
        self::IMPORT_FIELD => [
          '#type' => 'textarea',
          '#title' => $this->t('JSON'),
          '#rows' => 8,
          '#attributes' => [
            'class' => ['aie-import__code'],
            'spellcheck' => 'false',
            'data-aie-import-json' => '',
          ],
        ],
      ]) + [
        self::IMPORT_SETTINGS_FIELD => [
          '#type' => 'checkbox',
          '#title' => $this->t('Also use the provider and model saved in the file'),
          '#default_value' => TRUE,
        ],
      ],
      'foot' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aie-dialog__foot']],
        'submit' => [
          '#type' => 'submit',
          '#value' => $this->t('Import'),
          '#name' => self::IMPORT_BUTTON,
          '#button_type' => 'primary',
          '#submit' => ['::submitForm'],
          '#limit_validation_errors' => [
            [self::IMPORT_FIELD],
            [self::IMPORT_SETTINGS_FIELD],
            [self::IMPORT_ARCHIVE_FIELD],
          ],
        ],
      ],
      '#attached' => ['library' => ['ai_api_explorer/explorer.export']],
    ];
  }

  /**
   * Returns whether the form was submitted by the Import button.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return bool
   *   TRUE when this is an import.
   */
  protected function isImportRequest(FormStateInterface $form_state): bool {
    return ($form_state->getTriggeringElement()['#name'] ?? '') === self::IMPORT_BUTTON;
  }

  /**
   * Reads the pasted JSON and fills the form with it.
   *
   * The imported input is put in the form state, where getEditedRunInput()
   * finds it, so every field that already shows a stored run shows this too.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  protected function importRun(FormStateInterface $form_state): void {
    $form_state->setRebuild();
    if ($this->supportsArchiveExport()) {
      $this->importRunArchive($form_state);
      return;
    }
    try {
      $read = ExplorerRunExport::read((string) $form_state->getValue(self::IMPORT_FIELD), $this->exportFormat());
    }
    catch (\InvalidArgumentException $exception) {
      $this->messenger()->addError($exception->getMessage());
      return;
    }
    $input = $this->importInput($read['input']);
    if (!$input) {
      $this->messenger()->addError($this->t('The file holds nothing this explorer can use.'));
      return;
    }
    $this->applyImportedInput($form_state, $input, $read['settings']);
  }

  /**
   * Reads the uploaded archive and fills the form with it.
   *
   * The archive itself is deleted once it has been read: it was uploaded to
   * be imported, and its files are saved again as run files.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  protected function importRunArchive(FormStateInterface $form_state): void {
    $uploaded = (array) $form_state->getValue(self::IMPORT_ARCHIVE_FIELD);
    $file = $this->runManager()->loadOwnUpload((int) (reset($uploaded) ?: 0));
    $path = $file instanceof FileInterface ? $this->runManager()->filePath($file) : NULL;
    if ($path === NULL) {
      $this->messenger()->addError($this->t('Choose an archive to import.'));
      return;
    }
    try {
      $archive = ExplorerRunArchive::open($path, $this->exportFormat());
      $input = $this->importArchiveInput($archive);
    }
    catch (\InvalidArgumentException $exception) {
      $this->messenger()->addError($exception->getMessage());
      $file->delete();
      return;
    }
    $settings = $archive->getSettings();
    $file->delete();
    if (!$input) {
      $this->messenger()->addError($this->t('The archive holds nothing this explorer can use.'));
      return;
    }
    $this->applyImportedInput($form_state, $input, $settings);
  }

  /**
   * Turns an archive into the input to fill the form with.
   *
   * The keys that hold a file are replaced by the ID of the file saved from
   * the archive. Everything else goes through importInput(), the same way a
   * JSON import does.
   *
   * A run is imported whole or not at all. When one file the archive names
   * cannot be taken, the files already saved from it are deleted again and
   * the import fails, so the form never shows half a run as imported.
   *
   * @param \Drupal\ai_api_explorer\ExplorerRunArchive $archive
   *   The archive.
   *
   * @return array
   *   The input, or an empty array when there is nothing usable in it.
   *
   * @throws \InvalidArgumentException
   *   When the archive names a file that it does not hold, that cannot be
   *   read, or that this explorer does not take.
   */
  protected function importArchiveInput(ExplorerRunArchive $archive): array {
    $raw = $archive->getInput();
    $input = $this->importInput($raw);
    if (!$input) {
      return [];
    }
    $saved = [];
    try {
      foreach ($this->archiveFileKeys() as $key => $media_type) {
        $path = explode('.', $key);
        NestedArray::unsetValue($input, $path);
        $entry = NestedArray::getValue($raw, $path);
        // Export leaves out a file the run no longer has, so a missing key
        // is a field without a file. Anything else must name a file.
        if (empty($entry)) {
          continue;
        }
        if (!is_array($entry) || !is_string($entry['path'] ?? NULL)) {
          throw new \InvalidArgumentException((string) new TranslatableMarkup('The archive names a file for "@key" without saying where it is.', ['@key' => $key]));
        }
        $file = $this->importArchiveFile($archive, $entry, $media_type);
        $saved[] = $file;
        NestedArray::setValue($input, $path, (int) $file->id());
      }
    }
    catch (\Throwable $exception) {
      foreach ($saved as $file) {
        $file->delete();
      }
      throw $exception;
    }
    return $input;
  }

  /**
   * Saves one file out of an archive, when the explorer accepts it.
   *
   * @param \Drupal\ai_api_explorer\ExplorerRunArchive $archive
   *   The archive.
   * @param array $entry
   *   The file as run.json names it: path, filename and mime_type.
   * @param string $media_type
   *   The media type the field takes: image, audio or video.
   *
   * @return \Drupal\file\FileInterface
   *   The saved file.
   *
   * @throws \InvalidArgumentException
   *   When the archive does not hold the file, it cannot be read, or the
   *   explorer does not take it. The message says which.
   */
  protected function importArchiveFile(ExplorerRunArchive $archive, array $entry, string $media_type): FileInterface {
    $in_archive = (string) $entry['path'];
    $name = basename((string) ($entry['filename'] ?? '')) ?: basename($in_archive);
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
    $name = trim(substr($name, 0, 80), '-.');
    $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    $allowed = array_filter(explode(' ', $this->archiveExtensions($media_type)));
    if ($name === '' || !in_array($extension, $allowed, TRUE)) {
      throw new \InvalidArgumentException((string) new TranslatableMarkup('The archive holds "@name", which this explorer does not take. Accepted: @allowed.', [
        '@name' => is_scalar($entry['filename'] ?? NULL) ? (string) $entry['filename'] : $in_archive,
        '@allowed' => implode(', ', $allowed),
      ]));
    }
    if (!$archive->has($in_archive)) {
      throw new \InvalidArgumentException((string) new TranslatableMarkup('The archive names "@name" but does not hold it.', ['@name' => $in_archive]));
    }
    // Throws \InvalidArgumentException itself when the entry cannot be read.
    $contents = $archive->read($in_archive);
    // The extension says what the file should be; for an image the bytes are
    // read as well, so a renamed file is not saved as something it is not.
    if ($media_type === 'image' && @getimagesizefromstring($contents) === FALSE) {
      throw new \InvalidArgumentException((string) new TranslatableMarkup('The file "@name" in the archive is not an image.', ['@name' => $name]));
    }
    if ($contents === '') {
      throw new \InvalidArgumentException((string) new TranslatableMarkup('The file "@name" in the archive is empty.', ['@name' => $name]));
    }
    return $this->runManager()->saveFile($contents, $name);
  }

  /**
   * Puts an imported input in the form state for the fields to pick up.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array $input
   *   The input to fill the form with.
   * @param array $settings
   *   The settings from the file, which may hold the provider.
   */
  private function applyImportedInput(FormStateInterface $form_state, array $input, array $settings): void {
    $provider = $settings['provider'] ?? NULL;
    if ($form_state->getValue(self::IMPORT_SETTINGS_FIELD) && is_array($provider)) {
      $input['provider'] = array_intersect_key($provider, array_flip(['provider', 'model', 'config', 'use_default']));
    }

    // The fields show the imported values, not what was typed before. Only
    // these keys go: the form ID and build ID must stay, or an AJAX request
    // is answered with a whole page. The picked model goes only when the
    // file's provider replaces it.
    // A file picker is named after its field, not after the input key that
    // holds the file ID ("audio" shows "fid"), so the pickers are cleared by
    // name. An import replaces every file the form shows.
    // Other fields are named unlike their input key too ("label_mode" shows
    // "mode"), so every field of the form is cleared: an import replaces the
    // run, as Edit on a stored run does, and a field the file says nothing
    // about shows its default.
    $user_input = $form_state->getUserInput();
    $keys = [
      ...$this->importFormKeys($input),
      ...self::filePickerNames($form_state->getCompleteForm()),
      ...array_diff(self::fieldNames($form_state->getCompleteForm()), ['provider']),
      self::IMPORT_FIELD,
      self::IMPORT_ARCHIVE_FIELD,
    ];
    foreach ($keys as $key) {
      unset($user_input[$key]);
    }
    $form_state->setUserInput($user_input);
    $form_state->set(self::IMPORT_KEY, $input);
    $this->messenger()->addStatus($this->t('Imported the run from the file.'));
  }

  /**
   * Keeps the parts of an imported input this explorer knows.
   *
   * The JSON can come from anyone, so each explorer keeps only the keys and
   * the types it expects and drops the rest.
   *
   * @param array $input
   *   The input as the file holds it.
   *
   * @return array
   *   The input to fill the form with, or an empty array when there is
   *   nothing usable in it.
   */
  protected function importInput(array $input): array {
    return $input;
  }

  /**
   * Returns the form fields an import fills, by their top-level name.
   *
   * What was typed in these fields is dropped, so they show the imported
   * values. The fields are named like the keys of the input; an explorer
   * with a field that is worked out from another value adds it here.
   *
   * @param array $input
   *   The input from importInput(), with the provider when the file's
   *   provider is used.
   *
   * @return string[]
   *   The top-level names of the fields.
   */
  protected function importFormKeys(array $input): array {
    return array_keys($input);
  }

  /**
   * Returns the top-level names of the file pickers in a form.
   *
   * @param array $element
   *   The form, or a part of it.
   *
   * @return string[]
   *   The first part of the #parents of each ai_api_explorer_file element.
   */
  protected static function filePickerNames(array $element): array {
    $names = [];
    if (($element['#type'] ?? NULL) === 'ai_api_explorer_file' && isset($element['#parents'][0])) {
      $names[] = (string) $element['#parents'][0];
    }
    foreach (Element::children($element) as $key) {
      if (is_array($element[$key])) {
        $names = [...$names, ...self::filePickerNames($element[$key])];
      }
    }
    return array_values(array_unique($names));
  }

  /**
   * Returns the top-level names of the fields in a form.
   *
   * Buttons and the values the form API posts for itself, such as the build
   * ID and the token, are left out.
   *
   * @param array $element
   *   The form, or a part of it.
   *
   * @return string[]
   *   The first part of the #parents of each field.
   */
  protected static function fieldNames(array $element): array {
    $names = [];
    $name = $element['#parents'][0] ?? NULL;
    if (!empty($element['#input']) && empty($element['#is_button']) && is_string($name) && !str_starts_with($name, 'form_')) {
      $names[] = $name;
    }
    foreach (Element::children($element) as $key) {
      if (is_array($element[$key])) {
        $names = [...$names, ...self::fieldNames($element[$key])];
      }
    }
    return array_values(array_unique($names));
  }

  /**
   * Keeps the entries of an imported input that are plain values.
   *
   * An archive can come from anyone, so only scalars and lists of scalars
   * survive. Anything deeper is dropped, and the file entries are put back
   * afterwards by importArchiveInput() from the archive itself.
   *
   * @param array $input
   *   The input as the file holds it.
   * @param array $drop
   *   Keys to leave out, such as ones that only mean something on the site
   *   the run came from.
   *
   * @return array
   *   The entries to fill the form with.
   */
  protected static function importPlainValues(array $input, array $drop = []): array {
    $kept = [];
    foreach ($input as $key => $value) {
      if (!is_string($key) || in_array($key, $drop, TRUE)) {
        continue;
      }
      if (is_scalar($value)) {
        $kept[$key] = $value;
      }
      elseif (is_array($value) && count($value) === count(array_filter($value, 'is_scalar'))) {
        $kept[$key] = array_values($value);
      }
    }
    return $kept;
  }

  /**
   * Returns a value from an imported file as text.
   *
   * @param mixed $value
   *   The value from the file.
   *
   * @return string
   *   The text, or an empty string when the value is not a scalar.
   */
  protected static function importText(mixed $value): string {
    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * Returns a value from an imported file as a list of texts.
   *
   * @param mixed $value
   *   The value from the file.
   * @param bool $keep_empty
   *   Whether to keep the entries that are empty.
   *
   * @return string[]
   *   The texts, as a list.
   */
  protected static function importTextList(mixed $value, bool $keep_empty = FALSE): array {
    if (!is_array($value)) {
      return [];
    }
    $texts = array_map(static fn (mixed $item): string => self::importText($item), $value);
    return array_values($keep_empty ? $texts : array_filter($texts, static fn (string $item): bool => $item !== ''));
  }

  /**
   * Returns when a run happened, for people.
   *
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run.
   *
   * @return string
   *   For example "Today 15:31" or "Sep 24, 09:12".
   */
  protected function formatRunTime(ExplorerRunInterface $run): string {
    $created = $run->getCreatedTime();
    if (!$created) {
      return '';
    }
    $formatter = $this->dateFormatter;
    if (!$formatter || !$this->time) {
      return '';
    }
    if ($formatter->format($created, 'custom', 'Y-m-d') === $formatter->format($this->time->getRequestTime(), 'custom', 'Y-m-d')) {
      return (string) $this->t('Today @time', ['@time' => $formatter->format($created, 'custom', 'H:i')]);
    }
    return $formatter->format($created, 'custom', 'M j, H:i');
  }

  /**
   * Returns the input to fill the form with.
   *
   * An imported file wins over the ?run= query parameter, as the import
   * happens while the form is open and rebuilds it.
   *
   * @param \Drupal\Core\Form\FormStateInterface|null $form_state
   *   The form state, to pick up an imported run. Explorers without an
   *   import leave it out.
   *
   * @return array
   *   The stored input, or an empty array.
   */
  protected function getEditedRunInput(?FormStateInterface $form_state = NULL): array {
    $imported = $form_state?->get(self::IMPORT_KEY);
    if (is_array($imported) && $imported) {
      return $imported;
    }
    $uuid = (string) $this->getRequest()->query->get('run', '');
    $run = $uuid !== '' ? $this->runManager()->loadOwnRun($uuid, $this->getPluginId()) : NULL;
    return $run ? $run->getInput() : [];
  }

  /**
   * Returns the run and file picked with "Use as source", if valid.
   *
   * Reads the ?source= run UUID and ?file= file ID query parameters. The
   * run must be the current user's and the file one of its files.
   *
   * @return array|null
   *   An array with the run and the file, or NULL.
   */
  protected function getSourceFromRequest(): ?array {
    $query = $this->getRequest()->query;
    $uuid = (string) $query->get('source', '');
    $fid = (int) $query->get('file', 0);
    $run = $uuid !== '' ? $this->runManager()->loadOwnRun($uuid) : NULL;
    if (!$run || !$fid) {
      return NULL;
    }
    foreach ($run->getFiles() as $file) {
      if ((int) $file->id() === $fid) {
        return ['run' => $run, 'file' => $file];
      }
    }
    return NULL;
  }

  /**
   * Builds a "Use as source" link that opens a file in another explorer.
   *
   * @param string $explorer
   *   The plugin ID of the explorer to open.
   * @param \Drupal\ai_api_explorer\Entity\ExplorerRunInterface $run
   *   The run the file belongs to. An unsaved run, kept in the form state
   *   while history is off, passes only the file, and the runs stay apart.
   * @param \Drupal\file\FileInterface $file
   *   The file.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The link text.
   *
   * @return array
   *   The render array.
   */
  protected function useAsSourceLink(string $explorer, ExplorerRunInterface $run, FileInterface $file, string|TranslatableMarkup|null $label = NULL): array {
    $query = $run->isNew() ? ['file' => $file->id()] : ['source' => $run->uuid(), 'file' => $file->id()];
    return [
      '#type' => 'link',
      '#title' => Markup::create(ExplorerUi::icon('link', 14) . '<span class="aie-btn__label">' . Html::escape((string) ($label ?? $this->t('Use as source'))) . '</span>'),
      '#url' => Url::fromRoute('ai_api_explorer.form.' . $explorer, [], [
        'query' => $query,
      ]),
      '#attributes' => ['class' => ['aie-btn', 'aie-btn--sm']],
    ];
  }

  /**
   * Returns the results region for the AJAX response, with any errors.
   *
   * @param array $form
   *   The rebuilt form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The results region.
   */
  protected function resultsResponse(array &$form, FormStateInterface $form_state): array {
    $results = $form['results'];
    if ($form_state->hasAnyErrors() && !isset($results['messages'])) {
      $results['messages'] = [
        '#type' => 'status_messages',
        '#weight' => -100,
      ];
    }
    return $results;
  }

  /**
   * Ajax callback accounting for the different form structure.
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return mixed
   *   The correct section of the form.
   *
   * @see \Drupal\ai\Service\AiProviderFormHelper::loadModelsAjaxCallback
   */
  public static function loadModelsAjaxCallback(array &$form, FormStateInterface $form_state): mixed {
    $prefix = $form_state->getTriggeringElement()['#ajax']['data-prefix'];
    $form_state->setRebuild();
    return $form['left'][$prefix . 'ajax_prefix'];
  }

}
