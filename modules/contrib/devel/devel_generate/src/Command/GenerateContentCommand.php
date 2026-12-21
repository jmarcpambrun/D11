<?php

declare(strict_types=1);

namespace Drupal\devel_generate\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Create content.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Create content.',
  aliases: ['genc', 'devel-generate-content'],
  usages: ['devel-generate:content 20 5 --bundles=article --kill'],
)]
class GenerateContentCommand {

  use GenerateCommandTrait;

  public const string NAME = 'devel-generate:content';

  public const string PLUGIN_ID = 'content';

  /**
   * Create content.
   *
   * The arguments and options are read from the input by the plugin.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('Number of nodes to generate.')]
    string $num = '50',
    #[Argument('Maximum number of comments to generate.', name: 'max_comments')]
    string $maxComments = '0',
    #[Option('Delete all content before generating new content.')]
    bool $kill = FALSE,
    #[Option('A comma-delimited list of content types to create.')]
    string $bundles = 'page,article',
    #[Option('A comma delimited list of authors ids. Defaults to all users.')]
    ?string $authors = NULL,
    #[Option('A comma delimited list of role machine names to filter the random selection of users. Defaults to all roles.')]
    ?string $roles = NULL,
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
    #[Option('Add the content type label to the front of the node title')]
    bool $addTypeLabel = FALSE,
  ): int {
    return $this->generate(self::PLUGIN_ID, $input, $output, ['node']);
  }

}
