<?php

declare(strict_types=1);

namespace Drupal\views_rss_format\Hook;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for the views_rss_format module.
 */
class ViewsRssFormatHooks {

  use StringTranslationTrait;

  /**
   * Prepares variables for views RSS item templates.
   *
   * Default template: views-view-row-rss.html.twig.
   *
   * @param array $variables
   *   An associative array containing:
   *   - row: The raw results rows.
   *
   * @see template_preprocess_views_view_row_rss()
   */
  #[Hook('preprocess_views_view_row_rss')]
  public function preprocessViewsViewRowRss(array &$variables): void {
    $item = $variables['row'];

    $variables['title'] = $item->title;

    if (isset($item->link)) {
      $variables['link'] = UrlHelper::stripDangerousProtocols($item->link);
    }
    else {
      $variables['link'] = '';
    }

    // The description is the only place where we should find HTML.
    // @see https://validator.w3.org/feed/docs/rss2.html#hrelementsOfLtitemgt
    // If we have a render array, render it here and pass the result to the
    // template, letting Twig autoescape it.
    if (isset($item->description)) {
      $variables['description'] = $item->description;
    }

    $variables['item_elements'] = [];
    foreach ($item->elements as $element) {
      if (isset($element['attributes']) && is_array($element['attributes'])) {
        $element['attributes'] = new Attribute($element['attributes']);
      }
      $variables['item_elements'][] = $element;
    }
  }

}
