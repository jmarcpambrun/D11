<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Create media items.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create media items.',
  aliases: ['genmd', 'devel-generate-media'],
  usages: ['devel-generate:media 20 --media-types=image --kill'],
)]
class GenerateMediaCommand {

  use GenerateCommandTrait;

  public const string NAME = 'devel-generate:media';

  public const string PLUGIN_ID = 'media';

  /**
   * Create media items.
   *
   * The arguments and options are read from the input by the plugin.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('Number of media to generate.')]
    string $num = '50',
    #[Option('Delete all media items before generating new.')]
    bool $kill = FALSE,
    #[Option('A comma-delimited list of media types to create.')]
    ?string $mediaTypes = NULL,
    #[Option('An integer representing interval for insertion rate logging.')]
    string $feedback = '1000',
    #[Option('A comma delimited list of fields to omit when generating random values')]
    ?string $skipFields = NULL,
    #[Option('A comma delimited list of base field names to populate')]
    ?string $baseFields = NULL,
    #[Option('A comma-separated list of language codes')]
    ?string $languages = NULL,
  ): int {
    return $this->generate(self::PLUGIN_ID, $input, $output, ['media']);
  }

}
