<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelUuidCommand as BaseDevelUuidCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:uuid available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Generate a Universally Unique Identifier (UUID).',
  aliases: ['uuid', 'devel-uuid'],
)]
final class DevelUuidCommand extends BaseDevelUuidCommand {

  use AutowireTrait;

}
