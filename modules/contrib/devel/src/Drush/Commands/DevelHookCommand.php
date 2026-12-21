<?php

declare(strict_types=1);

namespace Drupal\devel\Drush\Commands;

use Drupal\devel\Command\DevelHookCommand as BaseDevelHookCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel:hook available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'List implementations of a given hook and optionally edit one.',
  aliases: ['fnh', 'fn-hook', 'hook', 'devel-hook'],
  usages: [
    'devel:hook cron',
    'devel:hook cron system',
    'devel:hook cron --editor="code --wait"',
  ],
)]
final class DevelHookCommand extends BaseDevelHookCommand {

  use AutowireTrait;

}
