<?php

namespace Drupal\views_timelinejs\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for views_timelinejs.
 */
class ViewsTimelineJsHooks {
  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Provides backward compatibility for sites that originally installed version
   * 8.x-3.0 which gave the TimelineJS CSS libraries a weight of "theme."
   *
   * Sets the configured TimelineJS library as a dependency of the
   * initialization JavaScript.
   *
   * @todo Remove the CSS group setting in the next major version.
   *
   * @see https://www.drupal.org/node/2856403
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(&$libraries, $extension): void {
    $config = $this->configFactory->get('views_timelinejs.settings');
    $library_group = $config->get('css_library_group');
    $valid_groups = [
      'component',
      'state',
      'theme',
    ];
    // Verify that the group has been set and that it is a valid group key.
    if ($extension == 'views_timelinejs' && isset($library_group) && in_array($library_group, $valid_groups)) {
      $libraries['timelinejs.cdn']['css'] = [
        $library_group => [
          'https://cdn.knightlab.com/libs/timeline3/latest/css/timeline.css' => [
            'type' => 'external',
          ],
        ],
      ];
      $libraries['timelinejs.local']['css'] = [
        $library_group => [
          '/libraries/timeline3/css/timeline.css' => [],
        ],
      ];
    }
    // Make the initialization JS depend on the selected Timeline library to
    // ensure correct asset ordering.
    $libraries['create_timeline']['dependencies'][] = 'views_timelinejs/timelinejs.' . $config->get('library_location');
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      // Help for the settings form.
      case 'views_timelinejs.admin':
        return '<p>' . $this->t('Configure how the Views TimelineJS plugin behaves on the site. Select whether to use a CDN or serve the library locally.') . '</p>';
    }
    return NULL;
  }

  /**
   * Prepares variables for the TimelineJS style template.
   *
   * Default template: views-timelinejs-view-timelinejs.html.twig.
   *
   * @param array $vars
   *   An associative array containing:
   *   - view: A ViewExecutable object.
   *   - rows: The raw row data.
   *   - timeline_options: TimelineJS presentation options.
   *   - timeline_font: The name of a TimelineJS font set.
   */
  #[Hook('preprocess_views_timelinejs_view_timelinejs')]
  public function preprocessTimeline(array &$vars): void {
    $config = $this->configFactory->get('views_timelinejs.settings');
    $library_location = $config->get('library_location');
    $view = $vars['view'];

    // Set a unique id attribute for the timeline embed div.  Also set a width
    // and height for the div.  This is required for proper styling of the
    // timeline.
    // @see https://timeline.knightlab.com/docs/instantiate-a-timeline.html
    $id = Html::getId('timelinejs_' . $view->storage->id() . '_' . $view->current_display);
    $style = 'width: ' . $vars['options']['timeline_options']['width'] . '; height: ' . $vars['options']['timeline_options']['height'] . ';';
    $vars['attributes'] = new Attribute(['id' => $id, 'style' => $style]);

    // Load required libraries and styles.
    $vars['#attached']['library'][] = 'views_timelinejs/timelinejs.' . $library_location;
    $vars['#attached']['library'][] = 'views_timelinejs/create_timeline';
    $vars['#attached']['drupalSettings']['TimelineJS'][$id] = [
      'options' => $this->sanitizeOptions($vars['options']['timeline_options']),
      'source' => $vars['rows'],
      'embed_id' => $id,
      'processed' => FALSE,
    ];
  }

  /**
   * Sanitizes the timeline options for print in drupalSettings.
   */
  protected function sanitizeOptions($options): array {
    // Sanitize the options.
    $options = array_map([Html::class, 'escape'], $options);
    // Remove empty values from the options before returning.
    return array_filter($options);
  }

}
