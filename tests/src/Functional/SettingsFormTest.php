<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\Tests\captchala\Functional;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Tests\BrowserTestBase;

/**
 * Verifies the CaptchaLa settings form loads, saves, and the captcha type
 * registers with the contrib captcha module.
 *
 * @group captchala
 *
 * @dependencies captcha
 */
final class SettingsFormTest extends BrowserTestBase {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['captcha', 'captchala'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Admin user with the CAPTCHA settings permission.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $adminUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->adminUser = $this->drupalCreateUser([
      'access content',
      'administer CAPTCHA settings',
      'skip CAPTCHA',
    ]);
  }

  /**
   * Anonymous + admin access checks for the settings page.
   */
  public function testSettingsPageAccess(): void {
    $session = $this->assertSession();

    $this->drupalGet('admin/config/services/captchala');
    $session->statusCodeEquals(403);

    $this->drupalLogin($this->adminUser);
    $this->drupalGet('admin/config/services/captchala');
    $session->statusCodeEquals(200);
    $session->pageTextContains('CaptchaLa');
    $session->pageTextContains('App Key');
    $session->pageTextContains('App Secret');
  }

  /**
   * Saving the form persists every field declared in schema.
   */
  public function testSettingsFormSaves(): void {
    $this->drupalLogin($this->adminUser);

    $appKey = $this->randomMachineName(24);
    $appSecret = $this->randomMachineName(48);

    $this->drupalGet('admin/config/services/captchala');
    $this->submitForm([
      'app_key' => $appKey,
      'app_secret' => $appSecret,
      'product' => 'popup',
      'lang' => 'auto',
      'skip_logged_in' => TRUE,
      'enable_validation_logging' => FALSE,
    ], 'Save configuration');

    $this->assertSession()->responseContains((string) $this->t('The configuration options have been saved.'));

    $config = $this->config('captchala.settings');
    $this->assertSame($appKey, $config->get('app_key'));
    $this->assertSame($appSecret, $config->get('app_secret'));
    $this->assertSame('popup', $config->get('product'));
    $this->assertSame('auto', $config->get('lang'));
    $this->assertTrue((bool) $config->get('skip_logged_in'));
    $this->assertFalse((bool) $config->get('enable_validation_logging'));
  }

  /**
   * The CaptchaLa captcha type must be advertised to the contrib captcha
   * module so admins can pick it for a form_id.
   */
  public function testCaptchaTypeIsRegistered(): void {
    $types = \captchala_captcha('list');
    $this->assertContains('captchala', $types);
  }

}
