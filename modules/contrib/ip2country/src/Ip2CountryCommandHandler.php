<?php

declare(strict_types=1);

namespace Drupal\ip2country;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shares lookup, status and update behavior between Drupal and Drush commands.
 */
final class Ip2CountryCommandHandler {
  use StringTranslationTrait;

  /**
   * Constructs the command handler.
   */
  public function __construct(
    private readonly StateInterface $stateService,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly CountryManagerInterface $countryManager,
    private readonly Ip2CountryLookupInterface $ip2countryLookup,
    private readonly Ip2CountryManagerInterface $ip2countryManager,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Updates the database using the site settings unless overridden.
   */
  public function update(OutputInterface $output, ?string $registry, ?string $batch_size, bool $checksum): int {
    $config = $this->configFactory->get('ip2country.settings');
    $registry = $registry ?: $config->get('rir');
    $batch_size ??= (string) $config->get('batch_size');
    if (!filter_var($batch_size, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
      $output->writeln((string) $this->t('Batch size must be a positive integer.'));
      return Command::INVALID;
    }

    $output->write((string) $this->t('Updating ...') . ' ');
    $rows = $this->ip2countryManager->updateDatabase(
      $registry,
      $checksum || $config->get('md5_checksum'),
      (int) $batch_size
    );
    $context = ['@registry' => mb_strtoupper($registry), '@rows' => $rows];
    if (!$rows) {
      $output->writeln((string) $this->t('Failed.'));
      $output->writeln((string) $this->t('Database update from @registry server FAILED.', $context));
      if ($config->get('watchdog')) {
        $this->loggerFactory->get('ip2country')->warning('Command-line database update from @registry server FAILED.', $context);
      }
      return Command::FAILURE;
    }

    $output->writeln((string) $this->t('Completed.'));
    $output->writeln((string) $this->t('Database updated from @registry server. Table contains @rows rows.', $context));
    if ($config->get('watchdog')) {
      $this->loggerFactory->get('ip2country')->notice('Command-line database update from @registry server. Table contains @rows rows.', $context);
    }
    return Command::SUCCESS;
  }

  /**
   * Returns one row keyed by address, or no rows if the lookup failed.
   */
  public function lookup(string $ip_address): array {
    if (!filter_var($ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
      return [];
    }
    $country_code = $this->ip2countryLookup->getCountry($ip_address);
    if (!$country_code) {
      return [];
    }
    return [
      $ip_address => [
        'ip_address' => $ip_address,
        'name' => (string) ($this->countryManager->getList()[$country_code] ?? $country_code),
        'country_code_iso2' => $country_code,
      ],
    ];
  }

  /**
   * Returns the time and source of the last database update.
   */
  public function status(): string {
    $update_time = $this->stateService->get('ip2country_last_update');
    if (!$update_time) {
      return (string) $this->t('Database is empty.');
    }
    // Drupal's console can start in UTC even when the site uses local time.
    $timezone = $this->configFactory->get('system.date')->get('timezone.default');
    return (string) $this->t('Database last updated on @date at @time from @registry server.', [
      '@date' => $this->dateFormatter->format($update_time, 'ip2country_date', '', $timezone),
      '@time' => $this->dateFormatter->format($update_time, 'ip2country_time', '', $timezone),
      '@registry' => mb_strtoupper($this->stateService->get('ip2country_last_update_rir')),
    ]);
  }

}
