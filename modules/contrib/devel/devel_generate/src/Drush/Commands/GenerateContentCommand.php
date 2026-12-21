<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateContentCommand as BaseGenerateContentCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:content available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create content.',
  aliases: ['genc', 'devel-generate-content'],
  usages: ['devel-generate:content 20 5 --bundles=article --kill'],
)]
final class GenerateContentCommand extends BaseGenerateContentCommand {

  use AutowireTrait;

}
