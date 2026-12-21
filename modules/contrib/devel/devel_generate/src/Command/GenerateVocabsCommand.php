<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Create vocabularies.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create vocabularies.',
  aliases: ['genv', 'devel-generate-vocabs'],
  usages: ['devel-generate:vocabs 3 --kill'],
)]
class GenerateVocabsCommand {

  use GenerateCommandTrait;

  public const string NAME = 'devel-generate:vocabs';

  public const string PLUGIN_ID = 'vocabulary';

  /**
   * Create vocabularies.
   *
   * The arguments and options are read from the input by the plugin.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('Number of vocabularies to generate.')]
    string $num = '1',
    #[Option('Delete all vocabs before generating new ones.')]
    bool $kill = FALSE,
  ): int {
    return $this->generate(self::PLUGIN_ID, $input, $output, ['taxonomy']);
  }

}
