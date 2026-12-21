<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateMenusCommand as BaseGenerateMenusCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:menus available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create menus.',
  aliases: ['genm', 'devel-generate-menus'],
  usages: ['devel-generate:menus 2 50 --kill'],
)]
final class GenerateMenusCommand extends BaseGenerateMenusCommand {

  use AutowireTrait;

}
