# Testing

## Static checks

Every PHP file must lint cleanly:

```bash
find . -name '*.php' -not -path './vendor/*' -exec php -l {} \;
```

The packaged tree must not look like several plugins. WordPress reads every `*.php` file in the plugin
root **and one directory below it** as a potential plugin, so a second `Plugin Name:` header would be
offered for activation ("The plugin does not have a valid header"):

```bash
sh tests/validate-plugin-layout.sh
```

## Redirect target (`redirect_to`) regression

`get_redirect_to()` must ignore a non-string `redirect_to` request value (for example
`?redirect_to[]=`) instead of passing it to `esc_url_raw()`, and must fall back to the
dashboard/home URL. It must never return a non-string value.

The check runs without WordPress by stubbing the core functions the method uses:

```bash
php tests/get-redirect-to.php
```

Expected output ends with `All redirect_to assertions passed.`. A non-zero exit code means the
fallback or the string handling regressed.

## JWKS validator

`ICC_GG_Sign_In_OpenID_Connect_JWT_Validator` is exercised without WordPress:
HTTP, options, transients and the object cache are stubbed, while the real
validator and the vendored `firebase/php-jwt` verify tokens signed with a
generated RSA key:

```bash
php tests/jwt-validator.php
```

Expected output ends with `All JWKS validator assertions passed.` The harness
covers skipping unusable keys (EC P-521 and encryption keys), malformed JWKS
entries, keeping the last good keys and backing off when the endpoint fails,
the 60-second retry while no keys are stored, concurrent key storage, refetching
an unknown `kid`, migration of the legacy transient, `Cache-Control max-age`,
the settings-save retry reset, UTF-8-safe failure logging (including multibyte
characters split at the 1024-byte limit) and rejection of HS256
algorithm-confusion and `alg: none` tokens. It also covers back-channel
logout token validation (signature, issuer, required claims, no `nonce`, `jti`)
and refusal to verify logout tokens with keys past their cache lifetime.

## Client ID token handling

```bash
php tests/client.php
```

Expected output ends with `All client assertions passed.` It checks that an
empty JWKS URI logs that ID token signatures are not verified and that HTTPS to
the token endpoint is relied on, and that a configured but unreachable JWKS URI
fails the login instead of skipping the signature check.

## Login form (password login and WooCommerce)

```bash
php tests/login-form.php
```

Expected output ends with `All login form assertions passed.` It checks the
Password Login rules (linked users, allowed roles, users with no role, no
distinction between a right and wrong password for blocked accounts, per-login
Application Password exemption and password reset blocking) and the
WooCommerce login button, auto-login, logout redirect and hook registration, plus the
wp-login.php actions that Auto Login and Force Redirect leave alone (including the
`icc_gg_sign_in_openid_connect_auto_login_skip_actions` filter). A child process
without WooCommerce loaded verifies that the checkout block still renders.

## Settings loading and sanitization

```bash
php tests/settings.php
```

Expected output ends with `All settings assertions passed.` It checks that
saved lists replace their defaults, constant-backed settings override saved
values and are not saved back, array values cannot leak into scalar settings,
the JWKS URI can be cleared, discovery import refuses HTTP outside local
development, and the new checkboxes, WooCommerce, Password Login and
Back-Channel Logout fields are registered.

## Client wrapper claims and refresh tokens

```bash
php tests/client-wrapper.php
```

Expected output ends with `All client wrapper assertions passed.` It checks
that a list claim such as `emails` formats as its first value (and other arrays
count as missing), that a refresh response without a new `refresh_token`
keeps the stored one, that Disable SSL Verify only takes effect with
`WP_DEBUG` on and the environment type `local`, and that back-channel logout
ends only the matching session(s), rejects replays, stores the IDP `sid` at
login and carries the WooCommerce logout redirect through the end session
endpoint.

## Translations and RTL

The bundled catalogs in `languages/` are compiled and validated without WordPress:

```bash
sh tests/build-translations.sh --check-pot
```

The script compiles every `.po` with `msgfmt --check --check-format`, fails on `fuzzy`, `untranslated`
or `obsolete` entries, fails when a catalog is missing an entry the `.pot` has and, with
`--check-pot`, re-extracts the strings with `xgettext` and fails when the committed template is stale.
It ends with `✅ All translation catalogs compiled.`

Two smaller harnesses run on their own and are also invoked by the script:

```bash
php tests/check-translations.php    # parses the compiled .mo files
php tests/check-i18n-bootstrap.php  # loads the plugin and checks the i18n wiring
```

`check-translations.php` only needs PHP (`msgfmt` is used when installed) and verifies, per locale,
that the catalog compiles, that no `msgstr` is empty, that placeholders and HTML markup survive
translation and that **Settings** really is translated. `check-i18n-bootstrap.php` stubs the
WordPress functions the plugin calls while loading, then asserts the textdomain hook, the locale
mapping (`pt-BR` → `pt_BR`, `en_GB` → `en_US`, `ar_SA` → `ar`, …), `is_rtl_locale()` and the
direction/body-class filters.

See [`i18n.md`](i18n.md) for the locale table, the loading logic and the translator rules.

## Release ZIP check

The only asset WordPress can install is `icc-gg-sign-in-openid-connect.zip`, whose single root folder
is the plugin folder:

```bash
unzip -Z1 icc-gg-sign-in-openid-connect.zip | cut -d/ -f1 | sort -u
# exactly one line: icc-gg-sign-in-openid-connect
```

Any other result (several lines) means the archive was built from the repository root and will fail
with *"The package contains more than one folder."*

## Forced update check (no WordPress needed)

`includes/icc-gg-sign-in-openid-connect-github-updater.php` only needs a handful of WordPress
functions, so the asset selection logic can be exercised with a stub harness in `/tmp`:

```php
<?php
define( 'ABSPATH', '/tmp/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ICC_GG_SIGN_IN_OPENID_CONNECT_BASENAME', 'icc-gg-sign-in-openid-connect/icc-gg-sign-in-openid-connect.php' );

$transients = array();
function get_site_transient( $key ) { global $transients; return isset( $transients[ $key ] ) ? $transients[ $key ] : false; }
function set_site_transient( $key, $value, $ttl = 0 ) { global $transients; $transients[ $key ] = $value; return true; }
function delete_site_transient( $key ) { global $transients; unset( $transients[ $key ] ); return true; }
function wp_remote_get( $url, $args = array() ) { return $GLOBALS['http_response']; }
function is_wp_error( $value ) { return false; }
function wp_remote_retrieve_response_code( $response ) { return 200; }
function wp_remote_retrieve_body( $response ) { return $response; }

class ICC_GG_Sign_In_OpenID_Connect { const VERSION = '6.0.0'; }

require '/path/to/plugin/includes/icc-gg-sign-in-openid-connect-github-updater.php';

// Feed the real asset list captured from the GitHub API.
$assets = json_decode( '[{"name":"wordpressiccopenidclient-6.0.0.zip","browser_download_url":"https://github.com/ivancarlosti/wordpressiccopenidclient/releases/download/v6.0.0/wordpressiccopenidclient-6.0.0.zip"},{"name":"icc-gg-sign-in-openid-connect.zip","browser_download_url":"https://github.com/ivancarlosti/wordpressiccopenidclient/releases/download/v6.0.0/icc-gg-sign-in-openid-connect.zip"}]' );
$GLOBALS['http_response'] = json_encode( array( 'tag_name' => 'v6.0.1', 'html_url' => 'https://github.com/ivancarlosti/wordpressiccopenidclient/releases/tag/v6.0.1', 'assets' => $assets ) );

$result = ICC_GG_Sign_In_OpenID_Connect_Github_Updater::check_for_updates();
// state: update, version: 6.0.1, installed: 6.0.0
```

`get_package_url()` must return the `…/download/v6.0.1/icc-gg-sign-in-openid-connect.zip` URL even
though `wordpressiccopenidclient-6.0.0.zip` is listed first — that ordering is what made "Update now"
intermittently fail.

## Manual verification in WordPress

1. `wp plugin list --name=icc-gg-sign-in-openid-connect` and note the installed version.
2. **Plugins → Installed Plugins** → **Check for updates**. Expect the success notice and, when a newer
   tag exists, a warning notice with **Update now** and **Release notes**.
3. Click **Update now** → the native upgrader runs and ends on the plugin page with the new version.
4. Open **Dashboard → Updates** and confirm the plugin is gone from the list.
5. Open **Settings → OpenID Connect** and confirm the footer renders the version, the update state and
   both links.
