<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelEventCommand as BaseDevelEventCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:event available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'List implementations of a given event and optionally edit one.',
  aliases: ['fne', 'fn-event', 'event'],
  usages: [
    'devel:event kernel.terminate',
    'devel:event kernel.terminate --editor="code --wait"',
  ],
)]
final class DevelEventCommand extends BaseDevelEventCommand {

  use AutowireTrait;

}
