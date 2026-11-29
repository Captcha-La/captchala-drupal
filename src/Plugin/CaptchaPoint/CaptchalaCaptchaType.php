<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\captchala\Plugin\CaptchaPoint;

use Captchala\Client;
use Captchala\Cms\Action;
use Captchala\Cms\Widget;
use Drupal\captchala\Service\TokenIssuer;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * CaptchaLa integration for the contrib `captcha` module.
 *
 * The contrib captcha module exposes captcha types registered via
 * hook_captcha(). This class is the body the captchala.module hooks
 * delegate to, so the integration stays DI-clean.
 *
 * Action mapping (form_id → action):
 *   user_login_form         → LOGIN
 *   user_register_form      → REGISTER
 *   user_pass               → LOST_PASSWORD
 *   user_pass_reset         → RESET_PASSWORD
 *   comment_*               → COMMENT
 *   contact_*               → CONTACT_FORM
 *   anything else           → GENERIC_FORM
 */
final class CaptchalaCaptchaType {

  use StringTranslationTrait;

  /**
   * Name of the hidden input the widget writes the pass token into.
   */
  public const TOKEN_FIELD = 'captchala_token';

  private ConfigFactoryInterface $configFactory;

  private Client $client;

  private TokenIssuer $tokenIssuer;

  private RequestStack $requestStack;

  private LanguageManagerInterface $languageManager;

  private AccountInterface $currentUser;

  private LoggerChannelInterface $logger;

  public function __construct(
    ConfigFactoryInterface $configFactory,
    Client $client,
    TokenIssuer $tokenIssuer,
    RequestStack $requestStack,
    LanguageManagerInterface $languageManager,
    AccountInterface $currentUser,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->configFactory = $configFactory;
    $this->client = $client;
    $this->tokenIssuer = $tokenIssuer;
    $this->requestStack = $requestStack;
    $this->languageManager = $languageManager;
    $this->currentUser = $currentUser;
    $this->logger = $loggerFactory->get('captchala');
  }

  /**
   * Build the captcha definition for the contrib captcha module.
   *
   * Returns the array shape expected by the 'generate' op: keys
   * `solution`, `captcha_validate`, `form`, `cacheable`.
   *
   * @return array
   *   Captcha definition.
   */
  public function generate($captchaSid = NULL): array {
    $config = $this->configFactory->get('captchala.settings');
    $appKey = trim((string) ($config->get('app_key') ?? ''));
    $appSecret = trim((string) ($config->get('app_secret') ?? ''));

    if ($appKey === '' || $appSecret === '') {
      if ($this->currentUser->hasPermission('administer CAPTCHA settings')) {
        \Drupal::messenger()->addWarning($this->t('CaptchaLa is not configured. <a href=":url">Enter your App Key and App Secret</a>. The Math challenge is shown until then.', [
          ':url' => Url::fromRoute('captchala.admin_settings_form')->toString(),
        ]));
      }
      // Fall back to the captcha module's Math captcha so the form is not
      // left unprotected.
      return captcha_captcha('generate', 'Math');
    }

    if ((bool) $config->get('skip_logged_in') && $this->currentUser->isAuthenticated()) {
      return [
        'solution' => 'captchala_skip',
        'captcha_validate' => 'captchala_captcha_validation',
        'form' => [
          'captcha_response' => [
            '#type' => 'hidden',
            '#value' => 'captchala_skip',
          ],
        ],
        'cacheable' => FALSE,
      ];
    }

    $action = $this->resolveAction($captchaSid);
    $bindUid = $this->currentUser->isAuthenticated()
      ? (string) $this->currentUser->id()
      : NULL;

    $issue = $this->tokenIssuer->issue($action, $bindUid);
    if (!$issue->isOk() || !$issue->getToken()) {
      $this->logger->warning('CaptchaLa widget not shown, falling back to the Math challenge: @error', [
        '@error' => $issue->getError() ?? 'unknown_error',
      ]);
      return captcha_captcha('generate', 'Math');
    }
    $serverToken = (string) $issue->getToken();
    // Each render carries its own server token; never let the internal page
    // cache serve one page (and token) to several visitors.
    \Drupal::service('page_cache_kill_switch')->trigger();

    $product = (string) ($config->get('product') ?? '');
    if (!in_array($product, ['bind', 'popup', 'float', 'embed'], TRUE)) {
      $product = 'bind';
    }
    $lang = trim((string) ($config->get('lang') ?? ''));
    if ($lang === 'auto' || $lang === '') {
      $lang = $this->languageManager->getCurrentLanguage()->getId();
    }

    $parts = Widget::renderParts($appKey, $serverToken, $action, [
      'product' => $product,
      'lang' => $lang,
    ]);

    $markup = $parts['markup'];
    if ($product === 'bind') {
      // In bind mode the challenge opens from the submit button and nothing
      // is mounted in the div, so drop the attribute that makes the loader
      // draw a placeholder bar there.
      $markup = str_replace(' data-captchala ', ' ', $markup);
    }

    return [
      // The solution is not compared with the response: validation is done
      // by the CaptchaLa API. It only has to be non-empty for the captcha
      // module's session bookkeeping.
      'solution' => 'captchala',
      'captcha_validate' => 'captchala_captcha_validation',
      'form' => [
        // captcha_response is the field the captcha module reads. The
        // widget's own hidden input (captchala_token) carries the pass
        // token; js/captchala-init.js mirrors it into captcha_response.
        'captcha_response' => [
          '#type' => 'hidden',
          '#default_value' => '',
          '#attributes' => [
            'data-captchala-response' => '1',
          ],
        ],
        'captchala_widget' => [
          // Markup and the per-widget boot script come from the SDK's
          // widget renderer; the loader itself is attached as a library.
          '#markup' => Markup::create($markup . '<script>' . $parts['inline_script'] . '</script>'),
          // Read by captchala_form_after_build() to bind the challenge to
          // the form's primary submit button.
          '#captchala_element_id' => $parts['element_id'],
          '#captchala_product' => $product,
          '#attached' => [
            'library' => ['captchala/loader'],
          ],
          '#suffix' => Markup::create('<noscript>' . $this->t('You need JavaScript enabled to complete CAPTCHA verification.') . '</noscript>'),
        ],
      ],
      // The server token is per render, so the form must not be cached.
      'cacheable' => FALSE,
    ];
  }

  /**
   * Validate the response captured from the form post.
   *
   * @param mixed $solution
   *   The solution stored at generate time.
   * @param mixed $response
   *   The submitted captcha_response value.
   * @param array $element
   *   The captcha form element.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   *
   * @return bool
   *   TRUE if validation passes, FALSE otherwise.
   */
  public function validate($solution, $response, array $element, FormStateInterface $formState): bool {
    if ($solution === 'captchala_skip') {
      return TRUE;
    }

    $request = $this->requestStack->getCurrentRequest();
    $passToken = '';
    if ($request) {
      $passToken = trim((string) ($request->request->get(self::TOKEN_FIELD) ?? ''));
    }
    if ($passToken === '' && is_string($response)) {
      $passToken = trim($response);
    }

    if ($passToken === '') {
      $formState->setErrorByName('captcha_response', $this->t('Please complete the CAPTCHA verification.'));
      $this->logIfEnabled('CaptchaLa validation failed: no token submitted.');
      return FALSE;
    }

    // The visitor IP is not sent: behind a CDN or reverse proxy the address
    // seen here can differ from the one the browser used.
    $result = $this->client->validate($passToken, FALSE, NULL);

    if ($result->isValid()) {
      // The token must have been issued for the form being submitted.
      $expected = self::mapFormIdToAction((string) $formState->getFormObject()->getFormId());
      $solvedFor = $result->getAction();
      // CaptchaLa's public test keys answer with the action "test".
      $isTestKey = str_starts_with((string) $this->configFactory->get('captchala.settings')->get('app_key'), 'test_');
      if ($solvedFor === NULL || $solvedFor === '' || $solvedFor === $expected || $isTestKey) {
        return TRUE;
      }
      $formState->setErrorByName('captcha_response', self::message('action_mismatch'));
      $this->logIfEnabled('CaptchaLa validation failed: token solved for @got, expected @want.', [
        '@got' => $solvedFor,
        '@want' => $expected,
      ]);
      return FALSE;
    }

    $code = $result->getError() ?? 'unknown_error';
    $formState->setErrorByName('captcha_response', self::message($code));
    $this->logIfEnabled('CaptchaLa validation failed: @code', ['@code' => $code]);
    return FALSE;
  }

  /**
   * User-facing message for an API error code.
   *
   * Raw codes are never shown to visitors.
   */
  public static function message(?string $code): TranslatableMarkup {
    switch ((string) $code) {
      case 'token_expired':
        return new TranslatableMarkup('The CAPTCHA verification expired. Please verify again.');

      case 'token_consumed':
        return new TranslatableMarkup('This CAPTCHA verification was already used. Please verify again.');

      case 'action_mismatch':
      case 'token_action_mismatch':
      case 'hostname_mismatch':
        return new TranslatableMarkup('The CAPTCHA verification does not match this form. Please verify again.');

      case 'request_failed':
        return new TranslatableMarkup('The CAPTCHA service could not be reached. Please try again shortly.');

      case 'rate_limit_exceeded':
        return new TranslatableMarkup('Too many CAPTCHA attempts. Please wait a moment and try again.');

      case 'invalid_app_key':
      case 'invalid_app_secret':
      case 'app_not_found':
      case 'app_disabled':
        return new TranslatableMarkup('CAPTCHA is not configured correctly on this site. Please contact the site administrator.');

      default:
        return new TranslatableMarkup('CAPTCHA verification failed. Please try again.');
    }
  }

  /**
   * Map the form being rendered to a CaptchaLa action.
   *
   * The captcha module records the form_id with each captcha session.
   */
  private function resolveAction($captchaSid): string {
    $formId = '';
    if ($captchaSid !== NULL && $captchaSid !== '') {
      $formId = (string) \Drupal::database()->select('captcha_sessions', 'cs')
        ->fields('cs', ['form_id'])
        ->condition('csid', (int) $captchaSid)
        ->execute()
        ->fetchField();
    }
    if ($formId === '') {
      $request = $this->requestStack->getCurrentRequest();
      $formId = $request ? (string) ($request->request->get('form_id', '') ?: '') : '';
    }
    return self::mapFormIdToAction($formId);
  }

  /**
   * Static mapping helper.
   */
  public static function mapFormIdToAction(string $formId): string {
    if ($formId === '') {
      return Action::GENERIC_FORM;
    }
    if ($formId === 'user_login_form' || $formId === 'user_login' || $formId === 'user_login_block') {
      return Action::LOGIN;
    }
    if ($formId === 'user_register_form') {
      return Action::REGISTER;
    }
    if ($formId === 'user_pass') {
      return Action::LOST_PASSWORD;
    }
    if (str_starts_with($formId, 'user_pass_reset')) {
      return Action::RESET_PASSWORD;
    }
    if (str_starts_with($formId, 'comment_')) {
      return Action::COMMENT;
    }
    if (str_starts_with($formId, 'contact_')) {
      return Action::CONTACT_FORM;
    }
    return Action::GENERIC_FORM;
  }

  /**
   * Log a message if validation logging is enabled in config.
   *
   * @param string $message
   *   The log message template.
   * @param array $context
   *   Optional log placeholders.
   */
  private function logIfEnabled(string $message, array $context = []): void {
    if ((bool) $this->configFactory->get('captchala.settings')->get('enable_validation_logging')) {
      $this->logger->info($message, $context);
    }
  }

}
