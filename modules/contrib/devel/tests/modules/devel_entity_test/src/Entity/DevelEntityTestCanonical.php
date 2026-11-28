<?php

namespace Drupal\devel_entity_test\Entity;

use Drupal\content_translation\ContentTranslationHandler;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\EntityTestAccessControlHandler;
use Drupal\entity_test\EntityTestDeleteForm;
use Drupal\entity_test\EntityTestForm;
use Drupal\entity_test\EntityTestListBuilder;
use Drupal\entity_test\EntityTestViewBuilder;
use Drupal\entity_test\EntityTestViewsData;

/**
 * Defines the test entity class.
 */
#[ContentEntityType(
  id: 'devel_entity_test_canonical',
  label: new TranslatableMarkup('Devel test entity with canonical link'),
  persistent_cache: FALSE,
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'bundle' => 'type',
    'label' => 'name',
    'langcode' => 'langcode',
  ],
  handlers: [
    'list_builder' => EntityTestListBuilder::class,
    'view_builder' => EntityTestViewBuilder::class,
    'access' => EntityTestAccessControlHandler::class,
    'form' => [
      'default' => EntityTestForm::class,
      'delete' => EntityTestDeleteForm::class,
    ],
    'route_provider' => [
      'html' => DefaultHtmlRouteProvider::class,
    ],
    'translation' => ContentTranslationHandler::class,
    'views_data' => EntityTestViewsData::class,
  ],
  links: [
    'canonical' => '/devel_entity_test_canonical/{devel_entity_test_canonical}',
  ],
  base_table: 'devel_entity_test_canonical',
  field_ui_base_route: 'entity.entity_test.admin_form',
)]
class DevelEntityTestCanonical extends EntityTest {

}
