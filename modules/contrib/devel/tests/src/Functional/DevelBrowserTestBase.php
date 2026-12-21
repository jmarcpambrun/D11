<?php

namespace Drupal\Tests\devel\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Browser test base class for Devel functional tests.
 *
 * DevelCommandsTest should not extend this class so that it can remain
 * independent and be used as a cut-and-paste example for other developers.
 */
abstract class DevelBrowserTestBase extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['devel', 'devel_test', 'block'];

  /**
   * Admin user.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $adminUser;

  /**
   * User with read-only Devel access, but no Devel admin permissions.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $develUser;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->adminUser = $this->drupalCreateUser([
      'access devel information',
      'access sensitive devel information',
      'administer devel settings',
      'administer site configuration',
      'edit configuration via devel',
      'edit state via devel',
      'reinstall modules via devel',
      'use devel maintenance actions',
      'view configuration via devel',
    ]);

    $this->develUser = $this->drupalCreateUser([
      'access devel information',
      'access sensitive devel information',
    ]);
  }

}
