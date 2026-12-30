<?php

declare(strict_types=1);

namespace Drupal\ip2country\Command;

use Drupal\ip2country\Ip2CountryCommandHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * Finds the country associated with an IPv4 address.
 */
#[AsCommand(
  name: 'ip2country:lookup',
  description: 'Finds the country associated with an IPv4 address.',
  aliases: ['ip-lookup', 'ip2country-lookup'],
)]
final class LookupCommand extends Command {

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
      ->addArgument('ip_address', InputArgument::REQUIRED, 'IPv4 address to look up.')
      ->addOption('format', NULL, InputOption::VALUE_REQUIRED, 'Output format (table, json or yaml).', 'table')
      ->addOption('field', NULL, InputOption::VALUE_REQUIRED, 'Print only ip_address, name or country_code_iso2.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $ip = $input->getArgument('ip_address');
    $rows = $this->handler->lookup($ip);
    if (!$rows) {
      $output->writeln('IP address not found in the database.');
      return self::FAILURE;
    }

    $field = $input->getOption('field');
    if ($field !== NULL) {
      if (!isset($rows[$ip][$field])) {
        $output->writeln('Unknown field. Choose ip_address, name or country_code_iso2.');
        return self::INVALID;
      }
      $output->writeln($rows[$ip][$field]);
      return self::SUCCESS;
    }

    switch ($input->getOption('format')) {
      case 'table':
        $io = new SymfonyStyle($input, $output);
        $io->table(['IP address', 'Country', 'Country code'], array_values($rows));
        break;

      case 'json':
        $output->writeln(json_encode($rows, JSON_THROW_ON_ERROR));
        break;

      case 'yaml':
        $output->write(Yaml::dump($rows, 3, 2));
        break;

      default:
        $output->writeln('Unknown format. Choose table, json or yaml.');
        return self::INVALID;
    }
    return self::SUCCESS;
  }

}
