<?php

declare(strict_types=1);

namespace Drupal\views_rss\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for Advanced Views RSS Feed.
 */
class ViewsRssHooks {

  /**
   * The core class providing the initial preprocess for the RSS theme hooks.
   */
  const CORE_THEME_HOOKS = 'Drupal\\views\\Hook\\ViewsThemeHooks';

  /**
   * The RSS theme hooks and their core initial preprocess methods.
   */
  const PREPROCESS_METHODS = [
    'views_view_rss' => 'preprocessViewsViewRss',
    'views_view_row_rss' => 'preprocessViewsViewRowRss',
  ];

  public function __construct(
    protected ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Whether core registers the RSS preprocess as an initial preprocess.
   */
  protected function hasInitialPreprocess(): bool {
    return method_exists(self::CORE_THEME_HOOKS, self::PREPROCESS_METHODS['views_view_rss']);
  }

  /**
   * Implements hook_theme().
   *
   * Newer Drupal core versions register the preprocess for the RSS templates as
   * an 'initial preprocess' on the theme hook, derived from the plugin's
   * provider. Since our plugins are provided by this module, that would be
   * lost, so the theme hooks are registered here instead.
   */
  #[Hook('theme')]
  public function theme(): array {
    if (!$this->hasInitialPreprocess()) {
      return [];
    }
    $path = $this->moduleExtensionList->getPath('views_rss') . '/templates';
    $variables = [
      'views_view_rss' => [
        'view' => NULL,
        'options' => NULL,
        'rows' => NULL,
        'title' => NULL,
      ],
      'views_view_row_rss' => [
        'view' => NULL,
        'options' => NULL,
        'row' => NULL,
        'field_alias' => NULL,
      ],
    ];
    $hooks = [];
    foreach (self::PREPROCESS_METHODS as $hook => $method) {
      $hooks[$hook] = [
        'variables' => $variables[$hook],
        'path' => $path,
        'template' => Html::cleanCssIdentifier($hook),
        'initial preprocess' => self::CORE_THEME_HOOKS . ':' . $method,
      ];
    }
    return $hooks;
  }

  /**
   * Implements hook_views_plugins_style_alter().
   */
  #[Hook('views_plugins_style_alter')]
  public function stylePluginsAlter(array &$plugins): void {
    if ($this->hasInitialPreprocess() && isset($plugins['rss_fields'])) {
      // The theme hook is registered in hook_theme() instead.
      $plugins['rss_fields']['register_theme'] = FALSE;
    }
  }

  /**
   * Implements hook_views_plugins_row_alter().
   */
  #[Hook('views_plugins_row_alter')]
  public function rowPluginsAlter(array &$plugins): void {
    if ($this->hasInitialPreprocess() && isset($plugins['views_rss_fields'])) {
      // The theme hook is registered in hook_theme() instead.
      $plugins['views_rss_fields']['register_theme'] = FALSE;
    }
  }

  /**
   * Implements hook_theme_registry_alter().
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(array &$registry): void {
    $module_dir = $this->moduleExtensionList->getPath('views_rss');

    // Use the twig file that comes with this module so that the CDATA wrapper
    // can be added.
    $registry['views_view_row_rss']['path'] = $module_dir . '/templates';

    // Use the custom twig file for the main RSS output to work around problems
    // outputting a LINK tag in Twig.
    $registry['views_view_rss']['path'] = $module_dir . '/templates';
  }

}
