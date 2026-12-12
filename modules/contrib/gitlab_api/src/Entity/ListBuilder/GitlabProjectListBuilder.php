<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Entity\ListBuilder;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * List builder for GitLab Project config entities.
 *
 * Redirects to the Servers collection when no server exists, because a
 * project requires a server. When servers exist but none is enabled, the
 * projects are listed with a warning, so they stay reachable.
 */
final class GitlabProjectListBuilder extends ConfigEntityListBuilder implements EntityHandlerInterface {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    /** @var static $instance */
    $instance = parent::createInstance($container, $entity_type);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * When no server exists, redirects to the server collection via
   * EnforcedResponseException — render() itself never returns a Response,
   * which keeps the parent's array return type honest.
   */
  public function render(): array {
    $serverStorage = $this->entityTypeManager->getStorage('gitlab_server');
    $hasServers = (bool) $serverStorage->getQuery()->accessCheck(FALSE)->count()->execute();
    if (!$hasServers) {
      $this->messenger()->addStatus($this->t('Add a GitLab server first; projects are configured against a server.'));
      throw new EnforcedResponseException(
        new RedirectResponse(Url::fromRoute('entity.gitlab_server.collection')->toString()),
      );
    }
    $hasEnabledServers = (bool) $serverStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', TRUE)
      ->count()
      ->execute();
    if (!$hasEnabledServers) {
      $this->messenger()->addWarning($this->t('No GitLab server is enabled, so no GitLab project can be used. Enable a GitLab server.'));
    }
    return parent::render();
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Label'),
      'server' => $this->t('Server'),
      'path' => $this->t('GitLab path'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\gitlab_api\Entity\GitlabProjectInterface $entity */
    return [
      'label' => $entity->label(),
      'server' => $entity->getServerId(),
      'path' => $entity->getGitLabProjectPath(),
      'status' => $entity->status() ? $this->t('Enabled') : $this->t('Disabled'),
    ] + parent::buildRow($entity);
  }

}
