<?php

declare(strict_types=1);

namespace Drupal\Tests\ip2country\Functional;

use Composer\InstalledVersions;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\Composer\ComposerIntegrationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;

/**
 * Tests the commands through the installed Drupal or legacy Drush executable.
 *
 * @group ip2country
 */
#[Group('ip2country')]
#[RunTestsInSeparateProcesses]
class Ip2CountryDrushCommandsTest extends BrowserTestBase {
  use ComposerIntegrationTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    \Drupal::state()->set('ip2country_populate_database_on_install', FALSE);
    \Drupal::service('module_installer')->install(['ip2country'], FALSE);
    \Drupal::service('module_installer')->install(['ip2country_test_fetch'], FALSE);
    $this->resetAll();
    $this->assertSame(5, \Drupal::service('ip2country.manager')->updateDatabase('all', TRUE));
  }

  /**
   * Runs a real command against this test's isolated site.
   */
  private function runCommand(array $args, int $expected = 0): string {
    // Drush 15 uses Drupal's console. Earlier Drush versions have their own
    // executable, including on core versions without the "dr" binary.
    if (InstalledVersions::isInstalled('drush/drush') && version_compare(InstalledVersions::getVersion('drush/drush'), '15', '<')) {
      $binary = InstalledVersions::getInstallPath('drush/drush') . '/drush';
    }
    elseif (method_exists($this, 'binDir')) {
      $binary = $this->binDir() . '/dr';
    }
    else {
      $this->fail('Install Drush 12.5 or 13 on core versions without the Drupal console.');
    }
    $process = new Process([$binary, '--no-interaction', ...$args], DRUPAL_ROOT, [
      'HTTP_USER_AGENT' => drupal_generate_test_ua($this->databasePrefix),
      'DRUPAL_DEV_SITE_PATH' => $this->siteDirectory,
    ]);
    $process->run();
    $this->assertSame($expected, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    return trim($process->getOutput());
  }

  /**
   * Tests the ip2country:status command.
   */
  public function testStatusCommand(): void {
    $update_time = \Drupal::state()->get('ip2country_last_update');
    $this->assertNotEmpty($update_time);
    $date = \Drupal::service('date.formatter')->format($update_time, 'ip2country_date');
    $time = \Drupal::service('date.formatter')->format($update_time, 'ip2country_time');
    $this->assertSame("Database last updated on $date at $time from ALL server.", $this->runCommand(['ip2country:status']));
    \Drupal::state()->delete('ip2country_last_update');
    $this->assertSame('Database is empty.', $this->runCommand(['ip-status']));
  }

  /**
   * Tests table, structured and single-field output with a synthetic allocation.
   */
  public function testLookupCommand(): void {
    $ip = '192.0.2.32';
    $table = $this->runCommand(['ip2country:lookup', $ip]);
    $this->assertMatchesRegularExpression('/IP address\s+Country\s+Country code/', $table);
    $this->assertMatchesRegularExpression('/192\.0\.2\.32\s+United States\s+US/', $table);
    $expected = [
      $ip => [
        'ip_address' => $ip,
        'name' => 'United States',
        'country_code_iso2' => 'US',
      ],
    ];
    $this->assertSame($expected, Yaml::decode($this->runCommand(['ip-lookup', $ip, '--format=yaml'])));
    $this->assertSame($expected, json_decode($this->runCommand(['ip2country-lookup', $ip, '--format=json']), TRUE, 512, JSON_THROW_ON_ERROR));
    $this->assertSame('United States', $this->runCommand(['ip2country:lookup', $ip, '--field=name']));
  }

  /**
   * Tests the ip2country:update command with the fixture registry.
   */
  public function testUpdateCommand(): void {
    $invalid = $this->runCommand(['ip2country:update', '--batch-size=0'], 2);
    $this->assertStringContainsString('Batch size must be a positive integer.', $invalid);
    $output = $this->runCommand(['ip2country:update', '--registry=all', '--checksum', '--batch-size=2']);
    $this->assertSame(5, \Drupal::service('ip2country.manager')->getRowCount());
    $this->assertSame("Updating ... Completed.\nDatabase updated from ALL server. Table contains 5 rows.", $output);
    $this->assertStringContainsString('Completed.', $this->runCommand(['ip2country-update', '--batch_size=1']));
  }

  /**
   * Tests that a failed registry download preserves the previous database.
   */
  public function testFailedUpdate(): void {
    \Drupal::state()->set('ip2country_test_fetch.fail', TRUE);
    $output = $this->runCommand(['ip-update', '--registry=apnic'], 1);
    $this->assertStringContainsString('Database update from APNIC server FAILED.', $output);
    $this->assertSame(5, \Drupal::service('ip2country.manager')->getRowCount());
  }

}
