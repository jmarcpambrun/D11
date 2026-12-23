<?php

declare(strict_types=1);

namespace Drupal\views_rss_media_getid3\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use JamesHeinrich\GetID3\GetID3;

/**
 * Hook implementations for the views_rss_media_getid3 module.
 */
class ViewsRssMediaGetid3Hooks {

  use StringTranslationTrait;

  /**
   * Implements hook_views_rss_item_elements_alter().
   */
  #[Hook('views_rss_item_elements_alter')]
  public function viewsRssItemElementsAlter(array &$elements): void {
    $elements['views_rss_media']['media:content']['preprocess functions'][] = 'views_rss_media_getid3_preprocess_media_content';
    $elements['views_rss_media']['media:thumbnail']['preprocess functions'][] = 'views_rss_media_getid3_preprocess_media_thumbnail';
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * Also used by the legacy hook_requirements() and install requirements.
   */
  #[Hook('runtime_requirements')]
  public function requirements(): array {
    $requirements = [];

    if (!class_exists(GetID3::class)) {
      $requirements['views_rss_media_getid3'] = [
        'title' => $this->t('Advanced Views RSS Feed: Media getID3'),
        'description' => $this->t('Advanced Views RSS Feed: Media getID3 requires the getID3 library, see the README.md file included in this module for details.'),
        // The enum replaces the REQUIREMENT_ERROR constant in Drupal 11.2+.
        'severity' => DeprecationHelper::backwardsCompatibleCall(
          currentVersion: \Drupal::VERSION,
          deprecatedVersion: '11.2',
          currentCallable: fn() => RequirementSeverity::Error,
          deprecatedCallable: fn() => REQUIREMENT_ERROR,
        ),
      ];
    }

    return $requirements;
  }

}
