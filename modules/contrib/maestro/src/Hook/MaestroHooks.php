<?php

namespace Drupal\maestro\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\maestro\Engine\MaestroEngine;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * General hook implementations for maestro: mail, toolbar and local tasks.
 */
class MaestroHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected AccountProxyInterface $currentUser,
    protected ModuleHandlerInterface $moduleHandler,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail($key, &$message, $params): void {
    // Dev note:
    // use hook_mail_alter to set a different subject line.
    $message['headers']['Content-Type'] = 'text/html; charset=UTF-8; format=flowed; delsp=yes';

    $default_subjects = [
      'assignment_notification' => $this->t('You have a new task assignment'),
      'reminder_notification' => $this->t('A reminder that you have outstanding tasks'),
      'escalation_notification' => $this->t('A task has been escalated to you'),
    ];
    if (isset($default_subjects[$key])) {
      $message['from'] = $this->configFactory->get('system.site')->get('mail');
      $subject = Html::escape($params['subject']);
      $message['subject'] = isset($subject) ? $subject : $default_subjects[$key];
      $message['body'][] = $params['message'];
    }
  }

  /**
   * Implements hook_toolbar() for adding the Maestro toolbar.
   */
  #[Hook('toolbar')]
  public function toolbar(): array {
    $items = [];

    $items['Maestro'] = [
      '#cache' => [
        'contexts' => ['user.permissions'],
      ],
    ];

    // Need at least this permission to view the maestro toolbar.
    if (!$this->currentUser->hasPermission('view maestro task console')) {
      return $items;
    }

    $items['Maestro'] += [
      '#type' => 'toolbar_item',
      '#weight' => 1,
      'tab' => [
        '#type' => 'link',
        '#title' => 'Maestro',
        '#url' => Url::fromRoute("<front>"),
        '#attributes' => [
          'title' => $this->t('Maestro menu'),
          'class' => ['toolbar-icon', 'toolbar-icon-devel'],
        ],
      ],
      'tray' => [
        'configuration' => [],
        '#attached' => [
          'library' => [
            'maestro/maestro-toolbar',
          ],
        ],
      ],
    ];

    if ($this->moduleHandler->moduleExists('maestro_taskconsole')) {
      $items['Maestro']['tray']['configuration'][] = [
        '#type' => 'link',
        '#title' => $this->t('Task Console'),
        '#url' => Url::fromUri("internal:/taskconsole"),
      ];
    }

    // Add more toolbar menu items depending on access.
    if ($this->currentUser->hasPermission('administer maestro templates')) {
      if ($this->moduleHandler->moduleExists('maestro_template_builder')) {
        $items['Maestro']['tray']['configuration'][] = [
          '#type' => 'link',
          '#title' => $this->t('Template Builder'),
          '#url' => Url::fromUri("internal:/maestro/templates/list"),
        ];
      }
    }

    if ($this->currentUser->hasPermission('administer maestro queue entities')) {
      $token = $this->configFactory->get('maestro.settings')->get('maestro_orchestrator_token');
      $items['Maestro']['tray']['configuration'][] = [
        '#type' => 'link',
        '#title' => $this->t('Run Orchestrator'),
        '#url' => Url::fromRoute("maestro.orchestrator", ['token' => $token]),
      ];
      $items['Maestro']['tray']['configuration'][] = [
        '#type' => 'link',
        '#title' => $this->t('Outstanding Tasks'),
        '#url' => Url::fromUri("internal:/outstanding-tasks"),
      ];
      $items['Maestro']['tray']['configuration'][] = [
        '#type' => 'link',
        '#title' => $this->t('All Active Tasks'),
        '#url' => Url::fromUri("internal:/maestro-all-in-production-tasks"),
      ];
      $items['Maestro']['tray']['configuration'][] = [
        '#type' => 'link',
        '#title' => $this->t('Workflow History'),
        '#url' => Url::fromUri("internal:/maestro-all-flows"),
      ];
    }

    return $items;
  }

  /**
   * Implements hook_menu_local_tasks_alter().
   */
  #[Hook('menu_local_tasks_alter')]
  public function menuLocalTasksAlter(&$data, $route_name): void {
    // If we're viewing/editing a node AND we have a maestro and queueid query
    // parameter.
    $query = $this->requestStack->getCurrentRequest()->query;
    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));
    if (($route_name == 'entity.node.edit_form' || $route_name == 'entity.node.canonical') && ($isMaestro > 0 || $queueID > 0) && MaestroEngine::canUserExecuteTask($queueID, $this->currentUser->id())) {
      $oldRouteParms = $data['tabs'][0]['entity.node.edit_form']['#link']['url']->getRouteParameters();
      $url = Url::fromRoute('entity.node.edit_form', ['node' => $oldRouteParms['node']], ['query' => ['maestro' => 1, 'queueid' => $queueID]]);
      $data['tabs'][0]['entity.node.edit_form']['#link']['url'] = $url;

      $oldRouteParms = $data['tabs'][0]['entity.node.canonical']['#link']['url']->getRouteParameters();
      $url = Url::fromRoute('entity.node.canonical', ['node' => $oldRouteParms['node']], ['query' => ['maestro' => 1, 'queueid' => $queueID]]);
      $data['tabs'][0]['entity.node.canonical']['#link']['url'] = $url;
    }
  }

}
