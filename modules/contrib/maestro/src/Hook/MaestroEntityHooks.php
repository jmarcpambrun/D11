<?php

namespace Drupal\maestro\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro\Form\MaestroContentTypeCompleteTask;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Entity hook implementations for maestro.
 */
class MaestroEntityHooks {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
    protected AccountProxyInterface $currentUser,
    protected FormBuilderInterface $formBuilder,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_update() for user.
   */
  #[Hook('user_update')]
  public function userUpdate(UserInterface $account): void {
    $old_name = $account->getOriginal()->getAccountName();
    if ($old_name != $account->getAccountName()) {
      // We have to update our production assignments.
      $storage = $this->entityTypeManager->getStorage('maestro_production_assignments');
      $assignmentIDs = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('assign_id', $old_name)
        ->execute();
      foreach ($storage->loadMultiple($assignmentIDs) as $assignRecord) {
        $assignRecord->set('assign_id', $account->getAccountName());
        $assignRecord->save();
      }
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_view_alter() for node.
   */
  #[Hook('node_view_alter')]
  public function nodeViewAlter(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display): void {
    $config = $this->configFactory->get('maestro.settings');
    $query = $this->requestStack->getCurrentRequest()->query;
    // Plain content and workflow views must never share a render-cache entry.
    // Declare the contexts even on plain views, which may be cached first.
    $cache = CacheableMetadata::createFromRenderArray($build);
    $contexts = ['url.query_args:maestro', 'url.query_args:queueid'];
    $sitewideToken = $config->get('maestro_sitewide_token');
    if ($sitewideToken != '') {
      $contexts[] = 'url.query_args:' . $sitewideToken;
    }
    $cache->addCacheContexts($contexts)->addCacheableDependency($config);
    if ($query->has('maestro') || $query->has('queueid') || ($sitewideToken != '' && $query->has($sitewideToken))) {
      // Assignment and task status may change independently of the node.
      // Rebuild workflow controls and recheck access on every workflow visit.
      $cache->setCacheMaxAge(0);
    }
    $cache->applyTo($build);

    $queueID = intval($query->get('queueid', 0));
    $isMaestro = intval($query->get('maestro', 0));

    // Check if we're using a sitewide token.
    if ($sitewideToken != '') {
      // See if the token exists in the URL.
      $tokenValue = Html::escape($query->get($sitewideToken, ''));
      if ($tokenValue != '') {
        $taskStatus = NULL;
        $processStatus = NULL;
        $tokenQueueID = MaestroEngine::getQueueIdFromToken($tokenValue);
        $queueRecord = NULL;
        if ($tokenQueueID) {
          $queueRecord = MaestroEngine::getQueueEntryById($tokenQueueID);
        }
        if ($queueRecord) {
          $processRecord = MaestroEngine::getProcessEntryById($queueRecord->process_id->getString());
          if ($processRecord) {
            $taskStatus = intval($queueRecord->status->getString());
            $processStatus = intval($processRecord->complete->getString());
          }
        }
        // This should be a valid token on an open task.
        if ($tokenQueueID !== FALSE && $taskStatus === 0 && $processStatus === 0) {
          // Since we have a token, we can transpose those values to our
          // QueueID variable.
          $queueID = $tokenQueueID;
          $isMaestro = 1;
        }
        else {
          // Just to be sure, deny access if someone is trying to reuse this
          // token.
          throw new AccessDeniedHttpException();
        }
      }
    }

    if ($display->getEntityTypeId() == 'entity_view_display' && $isMaestro > 0 && $queueID > 0 && MaestroEngine::canUserExecuteTask($queueID, $this->currentUser->id())) {
      $task = MaestroEngine::getTemplateTaskByQueueID($queueID);
      if ($task['tasktype'] == 'MaestroContentType' && isset($task['data']['show_maestro_buttons_on_view']) && $task['data']['show_maestro_buttons_on_view'] == 1) {
        $build['maestro_form'] = $this->formBuilder->getForm(MaestroContentTypeCompleteTask::class, $queueID);
        $build['maestro_form']['#weight'] = 1000;
      }

      $pvInfo = maestro_pv_info_render_array($task, $queueID, -1000);
      if (!empty($pvInfo)) {
        $build['maestro_pv_info'] = $pvInfo;
      }
    }
  }

}
