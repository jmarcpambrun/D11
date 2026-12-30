<?php

declare(strict_types=1);

namespace Drupal\ip2country\Command;

use Drupal\ip2country\Ip2CountryCommandHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Updates the Ip2Country database from a Regional Internet Registry.
 */
#[AsCommand(
  name: 'ip2country:update',
  description: 'Updates the Ip2Country database from a Regional Internet Registry.',
  aliases: ['ip-update', 'ip2country-update'],
)]
final class UpdateCommand extends Command {

  /**
   * Constructs the command.
   */
  public function __construct(private readonly Ip2CountryCommandHandler $handler) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addOption('registry', NULL, InputOption::VALUE_REQUIRED, 'Registry to use (all, afrinic, apnic, arin, lacnic or ripe).')
      ->addOption('batch-size', NULL, InputOption::VALUE_REQUIRED, 'Number of rows per insert.')
      ->addOption('batch_size', NULL, InputOption::VALUE_REQUIRED, 'Alias for --batch-size.')
      ->addOption('checksum', NULL, InputOption::VALUE_NONE, 'Verify the checksum of each download.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return $this->handler->update(
      $output,
      $input->getOption('registry'),
      $input->getOption('batch-size') ?? $input->getOption('batch_size'),
      $input->getOption('checksum'),
    );
  }

}
