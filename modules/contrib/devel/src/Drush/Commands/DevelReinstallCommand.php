<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelReinstallCommand as BaseDevelReinstallCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:reinstall available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Uninstall, and Install modules.',
  aliases: ['dre', 'devel-reinstall'],
  usages: ['devel:reinstall devel_generate,webprofiler'],
)]
final class DevelReinstallCommand extends BaseDevelReinstallCommand {

  use AutowireTrait;

}
