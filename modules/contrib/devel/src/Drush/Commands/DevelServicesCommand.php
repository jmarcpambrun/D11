<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelServicesCommand as BaseDevelServicesCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:services available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Get a list of available container services.',
  aliases: ['devel-container-services', 'dcs', 'devel-services'],
  usages: [
    'devel:services plugin.manager',
    'devel:services --format=json',
  ],
)]
final class DevelServicesCommand extends BaseDevelServicesCommand {

  use AutowireTrait;

}
