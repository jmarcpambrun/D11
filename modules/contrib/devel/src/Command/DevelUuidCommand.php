<?php

declare(strict_types=1);

namespace Drupal\devel\Command;

use Drupal\Component\Uuid\UuidInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates a UUID.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Generate a Universally Unique Identifier (UUID).',
  aliases: ['uuid', 'devel-uuid'],
)]
class DevelUuidCommand {

  public const string NAME = 'devel:uuid';

  public function __construct(
    protected readonly UuidInterface $uuid,
  ) {}

  /**
   * Prints a new UUID.
   */
  public function __invoke(OutputInterface $output): int {
    $output->writeln($this->uuid->generate());

    return Command::SUCCESS;
  }

}
