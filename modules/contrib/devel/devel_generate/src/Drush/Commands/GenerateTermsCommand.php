<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Drush\Commands;

use Drupal\devel_generate\Command\GenerateTermsCommand as BaseGenerateTermsCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes devel-generate:terms available to Drush 13 and 14.
 *
 * Drupal's dr discovers the parent class on its own. Attributes are not
 * inherited, so #[AsCommand] is repeated here.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create terms in specified vocabulary.',
  aliases: ['gent', 'devel-generate-terms'],
  usages: ['devel-generate:terms 20 --bundles=tags --kill'],
)]
final class GenerateTermsCommand extends BaseGenerateTermsCommand {

  use AutowireTrait;

}
