<?php

namespace Drupal\drd\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a DRD Auth attribute object.
 *
 * Plugin Namespace: Plugin\Auth.
 *
 * @see \Drupal\drd\Plugin\Auth\Manager
 * @see \Drupal\drd\Plugin\Auth\BaseInterface
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class Auth extends Plugin {

  /**
   * Constructs a DRD Auth attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   (optional) The label of the plugin.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly ?TranslatableMarkup $label = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
