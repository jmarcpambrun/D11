<?php

namespace Drupal\drd\Hook;

use Drupal\Core\Entity\EntityMalformedException;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\drd\Cleanup;
use Drupal\drd\Entity\DomainInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for drd.
 */
class DrdHooks {
  use StringTranslationTrait;

  /**
   * Constructs the hook implementations for drd.
   *
   * @param \Drupal\drd\Cleanup $cleanup
   *   The DRD cleanup service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   */
  public function __construct(
    #[Autowire(service: 'drd.cleanup')]
    protected Cleanup $cleanup,
    protected AccountProxyInterface $currentUser,
    protected RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->cleanup->execute();
  }

  /**
   * Implements hook_entity_operation().
   *
   * The $cacheability parameter was added in Drupal 11.3. It receives a default
   * value so that Drupal 10, which invokes this hook with a single argument,
   * keeps working.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $operations = [];
    if ($entity instanceof DomainInterface && !empty($entity->getName())) {
      try {
        $operations['reset'] = [
          'title' => $this->t('Reset'),
          'url' => $entity->toUrl('reset-form'),
          'weight' => 99,
        ];
      }
      catch (EntityMalformedException) {
        // @todo Log this exception.
      }
    }
    return $operations;
  }

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    $extra = [];
    $description = $this->t('DRD module element');
    foreach ([
      'drd_host',
      'drd_core',
      'drd_domain',
    ] as $type) {
      $extra[$type][$type]['display']['actions'] = [
        'label' => $this->t('Actions'),
        'description' => $description,
        'weight' => -100,
        'visible' => TRUE,
      ];
    }
    $extra['drd_domain']['drd_domain']['display']['latest_ping_status'] = [
      'label' => $this->t('Latest ping status'),
      'description' => $description,
      'weight' => -99,
      'visible' => TRUE,
    ];
    $extra['drd_domain']['drd_domain']['display']['messages'] = [
      'label' => $this->t('Messages'),
      'description' => $description,
      'weight' => -98,
      'visible' => TRUE,
    ];
    $extra['drd_domain']['drd_domain']['display']['queryresult'] = [
      'label' => $this->t('Query result'),
      'description' => $description,
      'weight' => -97,
      'visible' => TRUE,
    ];
    $extra['drd_domain']['drd_domain']['display']['review'] = [
      'label' => $this->t('Review'),
      'description' => $description,
      'weight' => 99,
      'visible' => TRUE,
    ];
    $extra['drd_domain']['drd_domain']['display']['status_report'] = [
      'label' => $this->t('Status Report'),
      'description' => $description,
      'weight' => 100,
      'visible' => TRUE,
    ];
    $extra['drd_domain']['drd_domain']['display']['monitoring'] = [
      'label' => $this->t('Monitoring'),
      'description' => $description,
      'weight' => 101,
      'visible' => TRUE,
    ];
    return $extra;
  }

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if ($this->currentUser->hasPermission('drd.access')) {
      $attachments['#attached']['library'][] = 'drd/general';
    }
  }

  /**
   * Implements hook_preprocess_HOOK().
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $path_args = explode('/', $this->routeMatch->getRouteObject()->getPath());
    $count = count($path_args);
    if ($count > 1 && $path_args[1] === 'drd') {
      $variables['attributes']['class'][] = 'drd';
      $classes = [];
      if ($count === 2) {
        $classes[] = 'drd-dashboard';
        $classes[] = 'drd-main-level';
      }
      else {
        $classes[] = 'drd-' . $path_args[2];
        if ($count === 3) {
          $classes[] = 'drd-main-level';
        }
      }
      $variables['attributes']['class'] = array_merge($variables['attributes']['class'], $classes);
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'drd_core' => [
        'render element' => 'elements',
      ],
      'drd_domain' => [
        'render element' => 'elements',
      ],
      'drd_host' => [
        'render element' => 'elements',
      ],
      'drd_major' => [
        'render element' => 'elements',
      ],
      'drd_project' => [
        'render element' => 'elements',
      ],
      'drd_release' => [
        'render element' => 'elements',
      ],
      'drd_requirement' => [
        'render element' => 'elements',
      ],
    ];
  }

}
