/**
 * @file
 * Mirrors the CaptchaLa pass token into the captcha module's
 * captcha_response field when the widget reports success.
 *
 * The widget markup and its boot script come from the CaptchaLa PHP SDK.
 * On success the boot script writes the token into the hidden
 * `captchala_token` input and dispatches a bubbling `captchala:success`
 * event with the result in event.detail.
 *
 * In "bind" mode the boot script submits the form programmatically after a
 * successful check, and a programmatic submit does not include the clicked
 * submit button. The button's name/value is carried in a hidden field so
 * Drupal sees the same triggering element as for a normal click.
 *
 * @license GPL-2.0-or-later
 */
(function (Drupal) {
  'use strict';

  // Same order the widget boot script uses to pick the button it binds to.
  var SUBMIT_SELECTORS = ['button[type=submit]', 'input[type=submit]', 'button:not([type])'];

  function boundButton(widget, form) {
    var sel = widget.getAttribute('data-bind-to');
    if (sel) {
      return document.querySelector(sel);
    }
    for (var i = 0; i < SUBMIT_SELECTORS.length; i++) {
      var b = form.querySelector(SUBMIT_SELECTORS[i]);
      if (b) {
        return b;
      }
    }
    return null;
  }

  function keepSubmitter(widget, form) {
    if ((widget.getAttribute('data-product') || 'bind') !== 'bind') {
      return;
    }
    var btn = boundButton(widget, form);
    if (!btn || !btn.name || form.querySelector('input[data-captchala-submitter]')) {
      return;
    }
    var hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = btn.name;
    hidden.value = btn.value || '';
    hidden.setAttribute('data-captchala-submitter', '1');
    form.appendChild(hidden);
  }

  Drupal.behaviors.captchalaInit = {
    attach: function (context) {
      var root = context && context.querySelectorAll ? context : document;
      var widgets = root.querySelectorAll('div[data-app-key][data-server-token]');
      widgets.forEach(function (widget) {
        if (widget.dataset.captchalaMirror === '1') {
          return;
        }
        widget.dataset.captchalaMirror = '1';

        var form = widget.closest('form');
        if (!form) {
          return;
        }
        widget.addEventListener('captchala:success', function (event) {
          var token = (event && event.detail && event.detail.token) || '';
          var input = form.querySelector('input[data-captchala-response]');
          if (input && token) {
            input.value = token;
          }
          if (token) {
            keepSubmitter(widget, form);
          }
        });
      });
    }
  };
})(Drupal);
