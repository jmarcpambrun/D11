<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateMediaCommand as BaseGenerateMediaCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:media available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create media items.',
  aliases: ['genmd', 'devel-generate-media'],
  usages: ['devel-generate:media 20 --media-types=image --kill'],
)]
final class GenerateMediaCommand extends BaseGenerateMediaCommand {

  use AutowireTrait;

}
