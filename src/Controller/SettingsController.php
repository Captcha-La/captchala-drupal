<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\captchala\Controller;

use Captchala\Client;
use Captchala\Cms\Action;
use Drupal\captchala\Service\TokenIssuer;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Backs the AJAX `test connection` endpoint declared in routing.yml.
 *
 * The settings form has its own AJAX-callback (\Drupal\captchala\Form\
 * SettingsForm::testConnectionAjax) wired through Drupal's AJAX form API.
 * This controller exposes the same check as a plain JSON endpoint so
 * external tooling can probe credentials
 * without rendering a form first.
 */
final class SettingsController extends ControllerBase {

  private RequestStack $requestStack;

  private Client $client;

  private TokenIssuer $tokenIssuer;

  public function __construct(
    RequestStack $requestStack,
    Client $client,
    TokenIssuer $tokenIssuer
  ) {
    $this->requestStack = $requestStack;
    $this->client = $client;
    $this->tokenIssuer = $tokenIssuer;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('request_stack'),
      $container->get('captchala.client'),
      $container->get('captchala.token_issuer')
    );
  }

  /**
   * Test the configured credentials by issuing a one-shot server token.
   */
  public function testConnection(): JsonResponse {
    $issue = $this->tokenIssuer->issue(Action::LOGIN, NULL);
    if ($issue->isOk() && $issue->getToken()) {
      return new JsonResponse([
        'ok' => TRUE,
        'expires_in' => $issue->getExpiresIn(),
      ]);
    }
    $code = $issue->getError() ?? 'unknown_error';
    return new JsonResponse([
      'ok' => FALSE,
      'error_code' => $code,
    ], 502);
  }

}
