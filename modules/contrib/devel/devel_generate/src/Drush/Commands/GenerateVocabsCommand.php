<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateVocabsCommand as BaseGenerateVocabsCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:vocabs available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create vocabularies.',
  aliases: ['genv', 'devel-generate-vocabs'],
  usages: ['devel-generate:vocabs 3 --kill'],
)]
final class GenerateVocabsCommand extends BaseGenerateVocabsCommand {

  use AutowireTrait;

}
