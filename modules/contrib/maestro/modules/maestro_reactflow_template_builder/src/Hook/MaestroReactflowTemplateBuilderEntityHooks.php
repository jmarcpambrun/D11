<?php

namespace Drupal\maestro_reactflow_template_builder\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Entity hook implementations for maestro_reactflow_template_builder.
 */
class MaestroReactflowTemplateBuilderEntityHooks {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_entity_operation().
   *
   * Adds a "React Editor" operation to every maestro_template entity row on
   * the /maestro/templates/list page, alongside the "Task Editor" link of the
   * diagram-js builder when maestro_template_builder is installed.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity): array {
    $operations = [];

    if ($entity->getEntityTypeId() !== 'maestro_template') {
      return $operations;
    }

    if (!$this->currentUser->hasPermission('administer maestro templates')) {
      return $operations;
    }

    $operations['reactflow_tasks'] = [
      'title' => $this->t('React Flow Editor'),
      'url' => Url::fromRoute('maestro_reactflow_template_builder.builder', ['templateMachineName' => $entity->id()]),
      'weight' => 0,
    ];

    return $operations;
  }

}
