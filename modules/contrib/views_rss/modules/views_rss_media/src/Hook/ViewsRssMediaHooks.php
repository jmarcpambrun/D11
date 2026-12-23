<?php

declare(strict_types=1);

namespace Drupal\views_rss_media\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for the views_rss_media module.
 */
class ViewsRssMediaHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_views_rss_namespaces().
   */
  #[Hook('views_rss_namespaces')]
  public function viewsRssNamespaces(): array {
    $namespaces['media'] = [
      'prefix' => 'xmlns',
      'uri' => 'http://search.yahoo.com/mrss/',
    ];
    return $namespaces;
  }

  /**
   * Implements hook_views_rss_item_elements().
   */
  #[Hook('views_rss_item_elements')]
  public function viewsRssItemElements(): array {
    $elements['media:content'] = [
      'description' => $this->t('Contains the primary metadata entries needed to index and organize media content.'),
      'preprocess functions' => ['views_rss_media_preprocess_item_content'],
      'help' => 'http://www.rssboard.org/media-rss#media-content',
    ];
    $elements['media:title'] = [
      'description' => $this->t('The title of the particular media object.'),
      'preprocess functions' => [
        'views_rss_htmlspecialchars',
        'views_rss_media_preprocess_item_text',
      ],
      'help' => 'http://www.rssboard.org/media-rss#media-title',
    ];
    $elements['media:description'] = [
      'description' => $this->t('Short description describing the media object typically a sentence in length.'),
      'preprocess functions' => [
        'views_rss_htmlspecialchars',
        'views_rss_media_preprocess_item_text',
      ],
      'help' => 'http://www.rssboard.org/media-rss#media-description',
    ];
    $elements['media:keywords'] = [
      'description' => $this->t('Highly relevant keywords describing the media object with typically a maximum of 10 words. The keywords and phrases should be comma-delimited.'),
      'help' => 'http://www.rssboard.org/media-rss#media-keywords',
    ];
    $elements['media:thumbnail'] = [
      'description' => $this->t('Allows particular images to be used as representative images for the media object.'),
      'preprocess functions' => ['views_rss_media_preprocess_item_thumbnail'],
      'help' => 'http://www.rssboard.org/media-rss#media-thumbnails',
    ];
    $elements['media:category'] = [
      'description' => $this->t('Allows a taxonomy to be set that gives an indication of the type of media content, and its particular contents.'),
      'preprocess functions' => ['views_rss_media_preprocess_item_category'],
      'help' => 'http://www.rssboard.org/media-rss#media-category',
    ];
    return $elements;
  }

}
