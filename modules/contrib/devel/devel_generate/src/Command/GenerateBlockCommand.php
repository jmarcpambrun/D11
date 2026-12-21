<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Create Block content blocks.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create Block content blocks.',
  aliases: ['genbc', 'devel-generate-block-content'],
  usages: ['devel-generate:block-content 20 --block_types=basic --kill'],
)]
class GenerateBlockCommand {

  use GenerateCommandTrait;

  public const string NAME = 'devel-generate:block-content';

  public const string PLUGIN_ID = 'block_content';

  /**
   * Create Block content blocks.
   *
   * The arguments and options are read from the input by the plugin.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('Number of blocks to generate.')]
    string $num = '50',
    #[Option('Delete all block content before generating new.')]
    bool $kill = FALSE,
    #[Option('A comma-delimited list of block content types to create.', name: 'block_types')]
    string $blockTypes = 'basic',
    #[Option('A comma delimited list of authors ids. Defaults to all users.')]
    ?string $authors = NULL,
    #[Option('An integer representing interval for insertion rate logging.')]
    string $feedback = '1000',
    #[Option('A comma delimited list of fields to omit when generating random values')]
    ?string $skipFields = NULL,
    #[Option('A comma delimited list of base field names to populate')]
    ?string $baseFields = NULL,
    #[Option('A comma-separated list of language codes')]
    ?string $languages = NULL,
    #[Option('A comma-separated list of language codes for translations.')]
    ?string $translations = NULL,
    #[Option('Add the block type label to the front of the node title')]
    bool $addTypeLabel = FALSE,
    #[Option('Create re-usable blocks. Disable for inline Layout Builder blocks, for example.')]
    bool $reusable = FALSE,
  ): int {
    return $this->generate(self::PLUGIN_ID, $input, $output, ['block_content']);
  }

}
