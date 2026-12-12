<?php

namespace Drupal\maestro;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Manages Maestro Engine Task plugins.
 *
 * Please see maestro.services.yml file.
 */
class MaestroEngineTasksPluginManager extends DefaultPluginManager {

  /**
   * Creates the discovery object.
   *
   * @param \Traversable $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler to invoke the alter hook with.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, handed to every task instance.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    $subdir = 'Plugin/EngineTasks';

    $plugin_interface = 'Drupal\maestro\MaestroEngineTaskInterface';

    // The name of the annotation class that contains the plugin definition.
    $plugin_definition_annotation_name = 'Drupal\Component\Annotation\Plugin';

    parent::__construct($subdir, $namespaces, $module_handler, $plugin_interface, $plugin_definition_annotation_name);

    $this->alterInfo('maestro_tasks_info');

    $this->setCacheBackend($cache_backend, 'maestro_tasks_info');
  }

  /**
   * {@inheritdoc}
   *
   * Hands the shared services used by MaestroTaskTrait to every task. Doing it
   * here, rather than in each plugin's constructor, means task plugins written
   * outside Maestro keep working without changes.
   */
  public function createInstance($plugin_id, array $configuration = []) {
    $instance = parent::createInstance($plugin_id, $configuration);
    if (method_exists($instance, 'setMaestroModuleHandler')) {
      $instance->setMaestroModuleHandler($this->moduleHandler);
    }
    if (method_exists($instance, 'setMaestroEntityTypeManager')) {
      $instance->setMaestroEntityTypeManager($this->entityTypeManager);
    }
    return $instance;
  }

}
