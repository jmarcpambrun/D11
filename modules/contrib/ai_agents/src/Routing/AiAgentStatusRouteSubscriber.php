<?php

declare(strict_types=1);

namespace Drupal\ai_agents\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\ai_agents\Controller\AiAgentStatusController;
use Drupal\modeler_api\ModelerApiPermissions;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds the routes to enable and disable an AI agent from the agent list.
 */
final class AiAgentStatusRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $list = $collection->get('entity.ai_agent.collection');
    if ($list === NULL) {
      return;
    }
    foreach (['enable', 'disable'] as $operation) {
      // Modeler API adds the same routes, but only when a modeler is
      // installed. Add them for sites that use only the agent form.
      if ($collection->get('entity.ai_agent.' . $operation) !== NULL) {
        continue;
      }
      $collection->add('entity.ai_agent.' . $operation, new Route(
        $list->getPath() . '/{ai_agent}/' . $operation,
        ['_controller' => AiAgentStatusController::class . '::' . $operation],
        [
          '_permission' => ModelerApiPermissions::getPermissionKey('edit', 'ai_agents_agent'),
          '_csrf_token' => 'TRUE',
        ],
        ['parameters' => ['ai_agent' => ['type' => 'entity:ai_agent']]],
      ));
    }
  }

}
