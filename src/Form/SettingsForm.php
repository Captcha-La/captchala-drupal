<?php

/**
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Drupal\captchala\Form;

use Captchala\Cms\Action;
use Drupal\captchala\Service\ClientFactory;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * CaptchaLa admin settings form.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'captchala_admin_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['captchala.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('captchala.settings');

    $form['credentials'] = [
      '#type' => 'details',
      '#title' => $this->t('Credentials'),
      '#open' => TRUE,
      '#description' => $this->t('Get an App Key and App Secret at <a href=":url">https://dash.captcha.la/</a>.', [
        ':url' => 'https://dash.captcha.la/',
      ]),
    ];

    $form['credentials']['app_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('App Key'),
      '#default_value' => $config->get('app_key'),
      '#maxlength' => 128,
      '#required' => TRUE,
    ];

    $hasSecret = (string) $config->get('app_secret') !== '';
    $form['credentials']['app_secret'] = [
      '#type' => 'password',
      '#title' => $this->t('App Secret'),
      '#description' => $hasSecret
        ? $this->t('A secret is saved. Leave empty to keep it.')
        : $this->t('Server-side only. It is never sent to the browser.'),
      '#maxlength' => 256,
      '#required' => !$hasSecret,
      '#attributes' => ['autocomplete' => 'new-password'],
    ];

    $form['credentials']['test_connection'] = [
      '#type' => 'button',
      '#value' => $this->t('Test connection'),
      '#ajax' => [
        'callback' => '::testConnectionAjax',
        'wrapper' => 'captchala-test-connection-result',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Verifying credentials...'),
        ],
      ],
      '#limit_validation_errors' => [
        ['app_key'],
        ['app_secret'],
      ],
    ];

    $form['credentials']['test_connection_result'] = [
      '#type' => 'markup',
      '#markup' => '<div id="captchala-test-connection-result"></div>',
    ];

    $form['widget'] = [
      '#type' => 'details',
      '#title' => $this->t('Widget'),
      '#open' => TRUE,
    ];

    $form['widget']['product'] = [
      '#type' => 'select',
      '#title' => $this->t('Product'),
      '#description' => $this->t('Choose the widget rendering style.'),
      '#options' => [
        'bind' => $this->t('Bind to the submit button (challenge runs when the form is submitted)'),
        'popup' => $this->t('Popup'),
        'float' => $this->t('Floating'),
        'embed' => $this->t('Inline embed'),
      ],
      '#default_value' => $config->get('product') ?: 'bind',
    ];

    $form['widget']['lang'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Language'),
      '#description' => $this->t('BCP-47 tag (e.g. <em>en</em>, <em>ja</em>, <em>pt-BR</em>) or <em>auto</em> to follow the site language.'),
      '#default_value' => $config->get('lang') ?: 'auto',
      '#size' => 16,
    ];

    $form['behaviour'] = [
      '#type' => 'details',
      '#title' => $this->t('Behaviour'),
      '#open' => TRUE,
    ];

    $form['behaviour']['skip_logged_in'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Skip CAPTCHA for logged-in users'),
      '#description' => $this->t('When enabled, authenticated users see no CAPTCHA challenge on protected forms.'),
      '#default_value' => (bool) $config->get('skip_logged_in'),
    ];

    $form['behaviour']['enable_validation_logging'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Log validation failures'),
      '#description' => $this->t('Logs failed CAPTCHA validations to the Drupal log. Useful for debugging.'),
      '#default_value' => (bool) $config->get('enable_validation_logging'),
    ];

    $form['help'] = [
      '#markup' => '<p>' . $this->t('After saving, set CaptchaLa as the captcha type for any form_id at the <a href=":url">CAPTCHA module settings page</a>.', [
        ':url' => Url::fromRoute('captcha_settings')->toString(),
      ]) . '</p>',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $secret = trim((string) $form_state->getValue('app_secret'));
    if ($secret === '') {
      $secret = (string) $this->config('captchala.settings')->get('app_secret');
    }
    $this->config('captchala.settings')
      ->set('app_key', trim((string) $form_state->getValue('app_key')))
      ->set('app_secret', $secret)
      ->set('product', (string) $form_state->getValue('product'))
      ->set('lang', (string) $form_state->getValue('lang'))
      ->set('skip_logged_in', (bool) $form_state->getValue('skip_logged_in'))
      ->set('enable_validation_logging', (bool) $form_state->getValue('enable_validation_logging'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * AJAX handler for the "Test connection" button.
   *
   * Requests a server token with the values currently in the form (the
   * saved secret is used when the secret field is empty).
   */
  public function testConnectionAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    $appKey = trim((string) $form_state->getValue('app_key'));
    $appSecret = trim((string) $form_state->getValue('app_secret'));
    if ($appSecret === '') {
      $appSecret = (string) $this->config('captchala.settings')->get('app_secret');
    }

    $response = new AjaxResponse();

    if ($appKey === '' || $appSecret === '') {
      $response->addCommand(new HtmlCommand('#captchala-test-connection-result',
        '<div class="messages messages--warning">' .
        (string) $this->t('Enter both App Key and App Secret before testing.') .
        '</div>'
      ));
      return $response;
    }

    // Build a transient client so we test the values currently in the
    // form rather than what's already saved.
    $client = ClientFactory::build($appKey, $appSecret);
    $issue = $client->issueServerToken(Action::LOGIN, NULL, 60, 1, NULL);

    if ($issue->isOk() && $issue->getToken()) {
      $response->addCommand(new HtmlCommand('#captchala-test-connection-result',
        '<div class="messages messages--status">' .
        (string) $this->t('Connection OK. CaptchaLa accepted your App Key and App Secret.') .
        '</div>'
      ));
      return $response;
    }

    $code = $issue->getError() ?? 'unknown_error';
    $response->addCommand(new HtmlCommand('#captchala-test-connection-result',
      '<div class="messages messages--error">' .
      (string) $this->t('Connection failed (@code). Check the App Key and App Secret.', [
        '@code' => $code,
      ]) .
      '</div>'
    ));
    return $response;
  }

}
