# CaptchaLa for Drupal

Anti-bot CAPTCHA powered by [CaptchaLa](https://captcha.la/),
integrated as a captcha type for the contrib
[CAPTCHA](https://www.drupal.org/project/captcha) module so site
administrators can apply CaptchaLa to **any form_id** with no code.

- Project page: https://www.drupal.org/project/captchala
- Issue queue: https://www.drupal.org/project/issues/captchala
- Source: https://git.drupalcode.org/project/captchala
- Vendor dashboard: https://dash.captcha.la/
- Support: <supply@captcha.la>

## Requirements

- Drupal 9, 10, or 11.
- PHP 8.1+.
- [`drupal/captcha`](https://www.drupal.org/project/captcha) ^2.0.
- A CaptchaLa account — sign up at <https://dash.captcha.la/> for an
  App Key and App Secret.

## Install

```bash
composer require drupal/captchala
drush en captchala captcha
```

## Configure

1. Visit **Administration → Configuration → Web services → CaptchaLa**
   (`/admin/config/services/captchala`).
2. Paste your App Key and App Secret. Click **Test connection** to
   verify.
3. Pick the widget product (popup / float / embed / bind), language,
   and the "skip CAPTCHA for logged-in users" toggle.
4. Save.
5. Open **Administration → Configuration → People → CAPTCHA module
   settings** (`/admin/config/people/captcha`). For each form_id you
   want to protect, pick **CaptchaLa** as the challenge type.

## How it works

1. When a protected form is rendered, the module requests a short-lived
   server token from CaptchaLa and passes it to the widget, which is loaded
   from `https://cdn.captcha-cdn.net/captchala-loader.js`.
2. The visitor completes the CaptchaLa check; the widget puts a one-time
   pass token into the form.
3. On submit, the module validates the pass token on your server and
   checks that it was issued for the same kind of form (login, registration, ...).
4. A missing, invalid, expired or reused token stops the submission with a
   normal form error.

If the App Key / App Secret are missing or the CaptchaLa API cannot be
reached when the form is rendered, the module falls back to the CAPTCHA
module's Math challenge so the form is never left unprotected.

Widget modes: **bind** (default; the check runs when the visitor presses
the form's submit button), **embed** (a verification bar inside the form),
**popup** and **float**.

## Form-id → action mapping

| Form ID | Action constant |
| --- | --- |
| `user_login_form`, `user_login`, `user_login_block` | `LOGIN` |
| `user_register_form` | `REGISTER` |
| `user_pass` | `LOST_PASSWORD` |
| `user_pass_reset*` | `RESET_PASSWORD` |
| `comment_*` | `COMMENT` |
| `contact_*`, `contact_message_form` | `CONTACT_FORM` |
| anything else | `GENERIC_FORM` |

## Privacy

This module uses the CaptchaLa service, a third-party service. The
visitor's browser loads the CaptchaLa widget from `cdn.captcha-cdn.net`
and talks to CaptchaLa to complete the check; your server sends the pass
token to the CaptchaLa service for verification.
See the CaptchaLa [privacy policy](https://captcha.la/privacy) and
[terms](https://captcha.la/terms).

## License

GPL-2.0-or-later.
