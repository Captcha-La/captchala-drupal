#!/usr/bin/env bash
# CaptchaLa Drupal module package.
#
# Produces release/drupal-<version>.zip containing the module folder
# `captchala/`. drupal.org distributes modules from git and resolves
# dependencies (captchala/captchala-php, drupal/captcha) through Composer,
# so no vendor/ directory is bundled.
#
# The build resolves the SDK the package asks for (captchala/captchala-php
# from Packagist, or CAPTCHALA_SDK_PATH = a local checkout used as a
# composer path repository for pre-release builds) and refuses to package
# when that SDK is older than 1.2.8.
#
#   ./build.sh
#   CAPTCHALA_SDK_PATH=/path/to/captchala-php ./build.sh
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
VERSION="${VERSION:-$(cat "$HERE/VERSION" 2>/dev/null || cat "$HERE/../VERSION")}"
OUT_DIR="$HERE/release"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

grep -q '"captchala/captchala-php": "^1.2.8"' "$HERE/composer.json" \
    || { echo "composer.json must require captchala/captchala-php ^1.2.8" >&2; exit 2; }

# Resolve the SDK alone and check its version.
SDK_CHECK="$(mktemp -d)"
trap 'rm -rf "$STAGE" "$SDK_CHECK"' EXIT
(
    cd "$SDK_CHECK"
    echo '{"require":{}}' > composer.json
    if [[ -n "${CAPTCHALA_SDK_PATH:-}" ]]; then
        composer config repositories.captchala-sdk \
            "{\"type\":\"path\",\"url\":\"${CAPTCHALA_SDK_PATH}\",\"options\":{\"symlink\":false,\"versions\":{\"captchala/captchala-php\":\"1.2.9\"}}}"
    fi
    composer require --no-interaction --no-progress --quiet 'captchala/captchala-php:^1.2.8'
)
# Require captchala/captchala-php 1.2.8 or newer in the bundled vendor/.
SDK_VERSION="$(php -r '$i = require $argv[1]; echo ltrim($i["versions"]["captchala/captchala-php"]["pretty_version"] ?? "", "v");' "$SDK_CHECK/vendor/composer/installed.php")"
if ! php -r 'exit(version_compare($argv[1], "1.2.8", ">=") ? 0 : 1);' "$SDK_VERSION"; then
    echo "bundled captchala-php (${SDK_VERSION:-unknown}) is older than 1.2.8; aborting" >&2
    exit 1
fi

rm -rf "$OUT_DIR"
mkdir -p "$OUT_DIR" "$STAGE/captchala"

tar -C "$HERE" \
    --exclude='./release' --exclude='./vendor' --exclude='./build.sh' \
    --exclude='./SUBMIT.md' --exclude='./composer.lock' --exclude='./.*' \
    -cf - . | tar -C "$STAGE/captchala" -xf -

( cd "$STAGE" && zip -qr "$OUT_DIR/drupal-${VERSION}.zip" captchala )
echo "==> wrote $OUT_DIR/drupal-${VERSION}.zip"
ls -lh "$OUT_DIR/drupal-${VERSION}.zip"
