<?php

namespace Drupal\maestro\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for maestro.
 */
class MaestroThemeHooks {

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
    protected ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'maestro_assignment_panel' => [
        'render element' => 'element',
      ],
      'maestro_actions' => [
        'variables' => ['links' => []],
        'initial preprocess' => static::class . ':preprocessMaestroActions',
      ],
      'maestro_status_bar' => [
        'variables' => [
          'stage_count' => 0,
          'stage_messages' => [],
          'current_stage' => 0,
          'current_stage_message' => '',
        ],
      ],
      'maestro_pv_info' => [
        'variables' => [
          'variable_name' => '',
          'variable_value' => '',
        ],
      ],
    ];
  }

  /**
   * Prepares variables for the maestro_actions template.
   *
   * Default template: maestro-actions.html.twig.
   *
   * Prepares action links without invoking the site theme's dropbutton
   * templates.
   *
   * @param array $variables
   *   An associative array containing:
   *   - links: The action links, each with a title, url and optional
   *     attributes.
   */
  public function preprocessMaestroActions(array &$variables): void {
    $variables['actions'] = [];
    $variables['menu_id'] = Html::getUniqueId('maestro-actions');
    foreach ($variables['links'] as $key => $link) {
      $action = [
        '#type' => 'link',
        '#title' => $link['title'],
        '#url' => $link['url'],
        '#attributes' => $link['attributes'] ?? [],
      ];
      $action['#attributes']['class'][] = 'maestro-actions__link';
      $variables['actions'][$key] = $action;
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for views_view_table.
   */
  #[Hook('theme_suggestions_views_view_table_alter')]
  public function themeSuggestionsViewsViewTableAlter(array &$suggestions, array $variables): void {
    // We are adding our own suggestion ONLY if the current view is our all
    // flows view AND the current display is the all_flows_full.
    $view = $variables['view'];
    if ($view->current_display == 'all_flows_full' && $view->id() == 'maestro_all_flows' && !$this->moduleHandler->moduleExists('maestro_taskconsole')) {
      $suggestions[] = 'views_view_table__maestro__' . $view->current_display;
    }
  }

  /**
   * Implements hook_theme_registry_alter().
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(&$theme_registry): void {
    // We need to rely on the rest of what Views does for us as we're messing
    // with the table output so we'll first tell the theme registry to have the
    // same settings as the original views table.
    $theme_registry['views_view_table__maestro__all_flows_full'] = $theme_registry['views_view_table'];

    // Now, we actually want to use our own template, which is inside of our
    // Maestro module templates folder.
    $theme_registry['views_view_table__maestro__all_flows_full']['template'] = 'views-view-table--maestro--all-flows-full';
    $theme_registry['views_view_table__maestro__all_flows_full']['path'] = $this->moduleExtensionList->getPath('maestro') . '/templates';
  }

}
