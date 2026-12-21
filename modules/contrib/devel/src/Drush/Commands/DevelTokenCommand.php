<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelTokenCommand as BaseDevelTokenCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:token available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'List available tokens.',
  aliases: ['token', 'devel-token'],
  usages: ['devel:token --format=json'],
)]
final class DevelTokenCommand extends BaseDevelTokenCommand {

  use AutowireTrait;

}
