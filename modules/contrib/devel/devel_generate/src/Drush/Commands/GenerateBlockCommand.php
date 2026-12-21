<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateBlockCommand as BaseGenerateBlockCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:block-content available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create Block content blocks.',
  aliases: ['genbc', 'devel-generate-block-content'],
  usages: ['devel-generate:block-content 20 --block_types=basic --kill'],
)]
final class GenerateBlockCommand extends BaseGenerateBlockCommand {

  use AutowireTrait;

}
