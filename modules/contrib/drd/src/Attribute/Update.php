<?php

namespace Drupal\drd\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a DRD Update attribute object.
 *
 * Plugin namespaces: Plugin\Update\Build, Plugin\Update\Deploy,
 * Plugin\Update\Finish, Plugin\Update\Process, Plugin\Update\Storage and
 * Plugin\Update\Test.
 *
 * @see \Drupal\drd\Update\Manager
 * @see \Drupal\drd\Update\PluginInterface
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class Update extends Plugin {

  /**
   * Constructs a DRD Update attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $admin_label
   *   (optional) The administrative label of the DRD Update.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly ?TranslatableMarkup $admin_label = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
