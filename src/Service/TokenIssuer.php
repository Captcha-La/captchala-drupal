<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\captchala\Service;

use Captchala\Client;
use Captchala\IssueResult;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Wraps Client::issueServerToken() with per-request memoisation.
 *
 * The contrib captcha module can build the captcha element more than once
 * during a single request (process + rebuild). Caching by (action, uid)
 * keeps one server token per action per request.
 *
 * The token is intentionally not bound to the visitor IP: behind a CDN or
 * reverse proxy, or for visitors on a private relay, the address Drupal sees
 * can differ from the one the browser uses to reach CaptchaLa, which would
 * reject legitimate visitors.
 */
final class TokenIssuer {

  /**
   * Token lifetime in seconds (API maximum).
   */
  public const TTL = 900;

  /**
   * Cached issuance results keyed by action|uid.
   *
   * @var array<string, \Captchala\IssueResult>
   */
  private array $cache = [];

  private Client $client;

  private LoggerChannelInterface $logger;

  private ConfigFactoryInterface $configFactory;

  public function __construct(
    Client $client,
    LoggerChannelFactoryInterface $loggerFactory,
    ConfigFactoryInterface $configFactory,
  ) {
    $this->client = $client;
    $this->logger = $loggerFactory->get('captchala');
    $this->configFactory = $configFactory;
  }

  /**
   * Issue (or fetch from request cache) a server_token for the given action.
   *
   * @param string $action
   *   One of \Captchala\Cms\Action::* constants.
   * @param string|null $bindUid
   *   Optional uid binding.
   *
   * @return \Captchala\IssueResult
   *   The (possibly cached) issuance result.
   */
  public function issue(string $action, ?string $bindUid = NULL): IssueResult {
    $key = $action . '|' . (string) $bindUid;

    if (isset($this->cache[$key])) {
      return $this->cache[$key];
    }

    $result = $this->client->issueServerToken(
      $action,
      NULL,
      self::TTL,
      NULL,
      ($bindUid !== NULL && $bindUid !== '') ? $bindUid : NULL
    );

    if (!$result->isOk()) {
      // Issuance failures are always worth an entry: they mean the widget
      // cannot be shown (wrong credentials, network problem, ...).
      $this->logger->warning('CaptchaLa server token request failed: @error', [
        '@error' => $result->getError() ?? 'unknown_error',
      ]);
    }

    $this->cache[$key] = $result;
    return $result;
  }

  /**
   * Forget cached tokens (e.g. on logout).
   */
  public function reset(): void {
    $this->cache = [];
  }

}
