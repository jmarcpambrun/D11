<?php

declare(strict_types=1);

namespace Drupal\ip2country\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\ip2country\Ip2CountryCommandHandler;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Legacy Drush commands for the Ip2Country module.
 */
final class Ip2CountryDrushCommands extends DrushCommands {
  use AutowireTrait;

  /**
   * Constructs the legacy Drush commands.
   */
  public function __construct(private readonly Ip2CountryCommandHandler $handler) {
    parent::__construct();
  }

  /**
   * Updates the Ip2Country database from a Regional Internet Registry.
   *
   * @param array $options
   *   An array of optional parameters used to update the database. This array
   *   may contain the following keys:
   *   - registry: The RIR. One of 'all', 'afrinic', 'apnic', 'arin', 'lacnic',
   *     or 'ripe'.
   *   - batch_size: Database table row insertion size.
   *   - checksum: Download verified with checksum if this option is present.
   *
   * @command ip2country:update
   * @aliases ip-update,ip2country-update
   *
   * @option registry
   *   Regional Internet Registry from which to get the data.
   *   Allowed values are 'all' (default), 'afrinic', 'apnic', 'arin', 'lacnic',
   *   or 'ripe'. If this is any other string value then all five registries
   *   will be contacted, and each will provide its own data. The default and
   *   preferred option is 'all'.
   * @option batch-size
   *   Row insertion batch size. Defaults to the configured batch size.
   * @option batch_size
   *   Row insertion batch size. Defaults to the configured batch size.
   * @option checksum
   *   Validate data integrity with the checksum.
   *
   * @usage drush ip2country:update --registry=ripe
   *   Updates Ip2Country database of ip/country associations.
   * @usage drush ip2country:update --registry=apnic --batch_size=200 --checksum
   *   Updates Ip2Country database with a batch size of 200 rows and verifies
   *   the updated data with the checksum.
   *
   * @validate-module-enabled ip2country
   */
  #[CLI\Command(name: 'ip2country:update', aliases: ['ip-update', 'ip2country-update'])]
  #[CLI\Help(description: 'Updates the Ip2Country database from a Regional Internet Registry.')]
  #[CLI\Option(name: 'registry', description: "Regional Internet Registry from which to get the data. Allowed values are 'all' (default), 'afrinic', 'apnic', 'arin', 'lacnic', or 'ripe'. If this is any other string value then all five registries will be contacted, and each will provide its own data. The default and preferred option is 'all'.")]
  #[CLI\Option(name: 'batch-size', description: "Row insertion batch size. Defaults to the configured batch size.")]
  #[CLI\Option(name: 'batch_size', description: 'Alias for --batch-size.')]
  #[CLI\Option(name: 'checksum', description: 'Validate data integrity with the checksum.')]
  #[CLI\Usage(name: 'drush ip2country:update --registry=ripe', description: 'Updates Ip2Country database of ip/country associations.')]
  #[CLI\Usage(name: 'drush ip2country:update --registry=apnic --batch_size=200 --checksum', description: 'Updates Ip2Country database with a batch size of 200 rows and verifies the updated data with the checksum.')]
  #[CLI\ValidateModulesEnabled(modules: ['ip2country'])]
  public function update(
    array $options = [
      'registry' => self::REQ,
      'batch-size' => self::REQ,
      'batch_size' => self::REQ,
      'checksum' => FALSE,
    ],
  ): int {
    $batch_size = $options['batch-size'] ?? $options['batch_size'] ?? NULL;
    return $this->handler->update(
      $this->output,
      $options['registry'] ?? NULL,
      $batch_size === NULL ? NULL : (string) $batch_size,
      (bool) $options['checksum'],
    );
  }

  /**
   * Finds the country associated with the given IP address.
   *
   * @param string $ip_address
   *   The IPV4 address to look up, in dotted-quad notation (e.g. 127.0.0.1).
   * @param array $options
   *   An array of optional parameters. Used for output formatting.
   *
   * @command ip2country:lookup
   * @aliases ip-lookup,ip2country-lookup
   *
   * @usage drush ip2country:lookup ip_address
   *   Returns a country code associated with the given IP address.
   * @usage drush ip2country:lookup ip_address --field=name
   *   Returns country name for the IP address.
   *
   * @table-style default
   * @field-labels
   *   ip_address: IP address
   *   name: Country
   *   country_code_iso2: Country code
   * @default-fields ip_address,name,country_code_iso2
   *
   * @validate-module-enabled ip2country
   *
   * @return \Consolidation\OutputFormatters\StructuredData\RowsOfFields
   *   Returns the country name and two-character ISO 3166 country code
   *   associated with the given IP address.
   */
  #[CLI\Command(name: 'ip2country:lookup', aliases: ['ip-lookup', 'ip2country-lookup'])]
  #[CLI\Help(description: 'Finds the country associated with the given IP address.')]
  #[CLI\Argument(name: 'ip_address', description: 'The IPV4 address to look up, in dotted-quad notation (e.g. 127.0.0.1).')]
  #[CLI\Usage(name: 'drush ip2country:lookup ip_address', description: 'Returns a country code associated with the given IP address.')]
  #[CLI\Usage(name: 'drush ip2country:lookup ip_address --field=name', description: 'Returns country name for the IP address.')]
  #[CLI\FieldLabels(labels: ['ip_address' => 'IP address', 'name' => 'Country', 'country_code_iso2' => 'Country code'])]
  #[CLI\DefaultFields(fields: ['ip_address', 'name', 'country_code_iso2'])]
  #[CLI\ValidateModulesEnabled(modules: ['ip2country'])]
  public function lookup(string $ip_address, array $options = ['format' => 'table']): RowsOfFields {
    $rows = $this->handler->lookup($ip_address);
    if (!$rows) {
      $this->output->writeln(dt('IP address not found in the database.'));
    }
    return new RowsOfFields($rows);
  }

  /**
   * Displays the time and RIR of the last database update.
   *
   * @command ip2country:status
   * @aliases ip-status,ip2country-status
   *
   * @usage drush ip2country:status
   *   Displays the last database update.
   *
   * @validate-module-enabled ip2country
   */
  #[CLI\Command(name: 'ip2country:status', aliases: ['ip-status', 'ip2country-status'])]
  #[CLI\Help(description: 'Displays the time and RIR of the last database update.')]
  #[CLI\Usage(name: 'drush ip2country:status', description: 'Displays the last database update.')]
  #[CLI\ValidateModulesEnabled(modules: ['ip2country'])]
  public function status(): void {
    $this->output->writeln($this->handler->status());
  }

}
