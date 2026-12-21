<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateUsersCommand as BaseGenerateUsersCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:users available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create users.',
  aliases: ['genu', 'devel-generate-users'],
  usages: ['devel-generate:users 20 --roles=editor --kill'],
)]
final class GenerateUsersCommand extends BaseGenerateUsersCommand {

  use AutowireTrait;

}
