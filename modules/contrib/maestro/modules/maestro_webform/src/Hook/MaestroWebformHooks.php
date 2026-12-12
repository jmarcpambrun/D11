<?php

namespace Drupal\maestro_webform\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * General hook implementations for maestro_webform.
 */
class MaestroWebformHooks {

  use StringTranslationTrait;

  public function __construct(
    protected RequestStack $requestStack,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      // Main module help for the maestro_webform module.
      case 'help.page.maestro_webform':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Maestro Webform Module') . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_menu_local_tasks_alter().
   */
  #[Hook('menu_local_tasks_alter')]
  public function menuLocalTasksAlter(&$data, $route_name): void {
    // If we're viewing/editing a submission AND we have a maestro and queueid
    // query parameter.
    $query = $this->requestStack->getCurrentRequest()->query;
    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));

    if (($route_name == 'entity.webform_submission.edit_form' || $route_name == 'entity.webform_submission.canonical') && ($isMaestro > 0 || $queueID > 0)) {
      $oldUrl = $data['tabs'][0]['entity.webform_submission.edit_form']['#link']['url'];
      $oldRouteParameters = $oldUrl->getRouteParameters();

      $url = Url::fromRoute('entity.webform_submission.edit_form', $oldRouteParameters, ['query' => ['maestro' => 1, 'queueid' => $queueID]]);
      $data['tabs'][0]['entity.webform_submission.edit_form']['#link']['url'] = $url;

      $url = Url::fromRoute('entity.webform_submission.canonical', $oldRouteParameters, ['query' => ['maestro' => 1, 'queueid' => $queueID]]);
      $data['tabs'][0]['entity.webform_submission.canonical']['#link']['url'] = $url;
    }
  }

}
