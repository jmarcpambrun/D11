<?php

declare(strict_types=1);

namespace Drupal\ip2country\Command;

use Drupal\ip2country\Ip2CountryCommandHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Displays the time and registry of the last database update.
 */
#[AsCommand(
  name: 'ip2country:status',
  description: 'Displays the time and registry of the last database update.',
  aliases: ['ip-status', 'ip2country-status'],
)]
final class StatusCommand extends Command {

  /**
   * Constructs the command.
   */
  public function __construct(private readonly Ip2CountryCommandHandler $handler) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $output->writeln($this->handler->status());
    return self::SUCCESS;
  }

}
