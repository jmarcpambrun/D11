<?php

namespace Drupal\ai_ckeditor\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai_ckeditor\Plugin\ConfigAction\AddItemsToToolbar;
use Drupal\ai_ckeditor\PreRender\PreRender;

/**
 * Contains ai_ckeditor module hooks implementations.
 */
class AiCKEditorHooks {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountProxyInterface $accountProxy,
    protected KeyValueExpirableFactoryInterface $keyValueExpirableFactory,
    protected ExtensionPathResolver $extensionPathResolver,
  ) {
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * Used on Drupal 11.3 and later. Older versions use the procedural
   * ai_ckeditor_requirements() in ai_ckeditor.install, which calls
   * ::assetsRequirements() as well.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    return $this->assetsRequirements();
  }

  /**
   * Builds the requirement describing whether the built JS assets exist.
   *
   * Drupal 12 and later load the UMD builds, older versions the DLL builds.
   *
   * @return array
   *   The requirements array, keyed by requirement name.
   */
  public function assetsRequirements(): array {
    $module_path = $this->extensionPathResolver->getPath('module', 'ai_ckeditor');
    $suffix = (int) explode('.', \Drupal::VERSION)[0] >= 12 ? '.umd.js' : '.js';
    $missing = [];
    foreach (['aickeditor', 'ai_balloon_menu'] as $name) {
      $asset = 'js/build/' . $name . $suffix;
      if (!file_exists($module_path . '/' . $asset)) {
        $missing[] = $asset;
      }
    }

    if (empty($missing)) {
      return [
        'ai_ckeditor_assets' => [
          'title' => $this->t('AI CKEditor assets'),
          'value' => $this->t('Built assets are present.'),
          'severity' => DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => RequirementSeverity::OK, fn() => REQUIREMENT_OK),
        ],
      ];
    }

    return [
      'ai_ckeditor_assets' => [
        'title' => $this->t('AI CKEditor assets'),
        'value' => $this->t('Built assets are missing.'),
        'description' => $this->t('The AI CKEditor plugin assets are not built, so the editor toolbar buttons will not load. Run <code>npm ci</code> and <code>npm run build</code> in <code>modules/ai_ckeditor</code> inside the AI module to generate them. See <code>docs/modules/ai_ckeditor/index.md</code> for details. Missing files: @files', [
          '@files' => implode(', ', $missing),
        ]),
        'severity' => DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => RequirementSeverity::Warning, fn() => REQUIREMENT_WARNING),
      ],
    ];
  }

  /**
   * Implements hook_element_info_alter().
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(array &$info): void {
    if (isset($info['text_format']['#pre_render'])) {
      $info['text_format']['#pre_render'][] = [
        PreRender::class,
        'textFormatPreRender',
      ];
    }
  }

  /**
   * Implements hook_library_info_alter().
   *
   * Drupal 12 provides CKEditor 5 as a UMD build (window.CKEDITOR) instead of
   * a DLL build (window.CKEditor5.dll), so it needs separately built plugins.
   *
   * @see https://www.drupal.org/node/3581531
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'ai_ckeditor' || (int) explode('.', \Drupal::VERSION)[0] < 12) {
      return;
    }
    $umd = [
      'ai_ckeditor' => 'js/build/aickeditor.umd.js',
      'ai_balloon_menu' => 'js/build/ai_balloon_menu.umd.js',
    ];
    foreach ($umd as $name => $file) {
      if (isset($libraries[$name])) {
        $libraries[$name]['js'] = [
          $file => ['preprocess' => FALSE, 'minified' => TRUE],
        ];
      }
    }
  }

  /**
   * Implements hook_form_alter().
   *
   * Attaches the editing entity's type, bundle, and id to drupalSettings
   * for any entity form that may render a CKEditor field. The client-side
   * AiDrupalDialog command reads this registry (keyed by form HTML id)
   * to populate the entity context payload sent to the AiRequest
   * controller, which loads the entity server-side (re-deriving the
   * bundle from it) and stores the result on ChatInput metadata for event
   * subscribers (e.g. ai_context) to consume. The bundle is sent so an
   * unsaved entity, which has no id yet, can still be scoped by bundle.
   *
   * This avoids URL parsing entirely, handles nested and AJAX-loaded forms,
   * and works for any entity type that uses a standard form controller.
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof EntityFormInterface) {
      return;
    }
    $entity = $form_object->getEntity();
    if (!$entity instanceof EntityInterface) {
      return;
    }
    $html_id = $form['#id'] ?? NULL;
    if (!$html_id) {
      return;
    }
    $form['#attached']['drupalSettings']['aiCkeditor']['entityContext'][$html_id] = [
      'entity_type' => $entity->getEntityTypeId(),
      'bundle' => $entity->bundle(),
      'id' => (string) ($entity->id() ?? ''),
    ];
  }

  /**
   * Implements hook_config_action_alter().
   */
  #[Hook('config_action_alter', order: new OrderAfter(['ckeditor5']))]
  public function configActionAlter(array &$definitions): void {
    // Drupal core is expected to ship its own pluralized
    // editor:addItemsToToolbar config action (see
    // https://www.drupal.org/i/3507570). Only register the ai_ckeditor
    // implementation when core has not defined it, so recipes can use
    // addItemsToToolbar on any supported core version and the core
    // implementation wins once it exists.
    if (empty($definitions['editor:addItemsToToolbar'])) {
      $definitions['editor:addItemsToToolbar'] = [
        'id' => 'editor:addItemsToToolbar',
        'class' => AddItemsToToolbar::class,
        'provider' => 'ai_ckeditor',
        'admin_label' => new TranslatableMarkup('Add multiple items to a CKEditor 5 toolbar'),
        'entity_types' => ['editor'],
      ];
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for system_modules_uninstall_confirm_form.
   */
  #[Hook('form_system_modules_uninstall_confirm_form_alter')]
  public function formSystemModulesUninstallConfirmFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $modules = $this->keyValueExpirableFactory->get('modules_uninstall')->get($this->accountProxy->id()) ?? [];
    if (!in_array('ai_ckeditor', $modules)) {
      return;
    }

    $toolbar_items = ['aickeditor', 'ai_balloon_menu'];
    /** @var \Drupal\editor\EditorInterface[] $editors */
    $editors = $this->entityTypeManager->getStorage('editor')->loadMultiple();
    $affected = [];
    foreach ($editors as $editor) {
      if ($editor->getEditor() !== 'ckeditor5') {
        continue;
      }
      $settings = $editor->getSettings();
      $items = $settings['toolbar']['items'] ?? [];
      if (!empty($items) && array_intersect($items, $toolbar_items)) {
        $affected[] = $editor->label();
      }
    }

    if (!empty($affected)) {
      $element = [
        '#type' => 'details',
        '#title' => $this->t('Editor configurations that will be updated'),
        '#open' => TRUE,
        'description' => [
          '#markup' => '<p>' . $this->t('The following editor configurations contain AI CKEditor toolbar items that will be removed:') . '</p>',
        ],
        'list' => [
          '#theme' => 'item_list',
          '#items' => $affected,
        ],
      ];

      // Insert before the 'description' element so all information appears
      // before the "Would you like to continue?" prompt.
      $pos = array_search('description', array_keys($form));
      if ($pos !== FALSE) {
        $form = array_merge(
          array_slice($form, 0, $pos, TRUE),
          ['ai_ckeditor_affected_editors' => $element],
          array_slice($form, $pos, NULL, TRUE)
        );
      }
      else {
        $form['ai_ckeditor_affected_editors'] = $element;
      }
    }
  }

}
