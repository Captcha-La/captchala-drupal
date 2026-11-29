<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\captchala\Service;

use Captchala\Client;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Builds a Captchala\Client from `captchala.settings` config.
 */
final class ClientFactory {

  /**
   * Service factory entry point.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   *
   * @return \Captchala\Client
   *   A configured Captchala SDK client.
   */
  public static function create(ConfigFactoryInterface $configFactory): Client {
    $config = $configFactory->get('captchala.settings');
    return self::build(
      (string) ($config->get('app_key') ?? ''),
      (string) ($config->get('app_secret') ?? '')
    );
  }

  /**
   * Builds a client for the given credentials.
   *
   * @param string $appKey
   *   The App Key.
   * @param string $appSecret
   *   The App Secret.
   *
   * @return \Captchala\Client
   *   The SDK client.
   */
  public static function build(string $appKey, string $appSecret): Client {
    return new Client(trim($appKey), trim($appSecret));
  }

}
