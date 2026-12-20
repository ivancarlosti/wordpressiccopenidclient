# Port WooCommerce login, Password Login and back-channel logout from upstream

## Context

Upstream `oidc-wp/openid-connect-generic` shipped three features in December 2026:

- `bd26de4929` — WooCommerce login button placement, auto login and logout redirect (#684);
- `6e26495e02` — OpenID Connect back-channel logout and fresh-JWKS logout token verification (#716);
- `649752d3c1` — Password Login setting to require OpenID Connect (#715).

This repository is a derivative copy with renamed classes, files, text domain and
hooks, plus local customizations. All three changes were adapted to the local names
and hooks rather than copied over.

## Decisions

| Upstream | Decision | Notes |
|---|---|---|
| `bd26de4929` | ADAPT | Keep local login form, settings page and wrapper customizations. Use local hook/action prefixes, `icc-gg-sign-in-openid-connect-*` CSS classes, `icc_gg_sign_in_openid_connect_login_button_text` filter and local WooCommerce logout flow. |
| `6e26495e02` | ADAPT | Port back-channel logout to the local wrapper, client and JWT validator. Keep the already-ported JWKS key-type hardening, add `ALLOWED_CLOCK_SKEW`, fresh-key requirement, logout-token claims validation, replay protection, session `sid` storage and local `icc_gg_sign_in_openid_connect_backchannel_logout` action. |
| `649752d3c1` | ADAPT | Port Password Login, checkboxes field type, `array_replace()` defaults merge and settings sanitization guards. Check the fork's local subject-identity option key and login button filter name. |

## Files

- `includes/icc-gg-sign-in-openid-connect-client-wrapper.php`
- `includes/icc-gg-sign-in-openid-connect-client.php`
- `includes/icc-gg-sign-in-openid-connect-jwt-validator.php`
- `includes/icc-gg-sign-in-openid-connect-login-form.php`
- `includes/icc-gg-sign-in-openid-connect-option-settings.php`
- `includes/icc-gg-sign-in-openid-connect-settings-page.php`
- `icc-gg-sign-in-openid-connect.php`
- `languages/…` (new/changed strings, compiled catalogs)
- `README.md`, `docs/testing.md`
- `tests/jwt-validator.php`, `tests/client-wrapper.php`, `tests/login-form.php`, `tests/settings.php`

## Validation

- `find . -name '*.php' -not -path './vendor/*' -exec php -l {} \;`
- `php tests/get-redirect-to.php`
- `php tests/jwt-validator.php`
- `php tests/client-wrapper.php`
- `php tests/login-form.php`
- `php tests/settings.php`
- `sh tests/validate-plugin-layout.sh`
- `sh tests/build-translations.sh --check-pot`

## Risks

- Back-channel logout requires the JWKS endpoint and a configured/derivable issuer;
  providers must be configured with `admin-ajax.php?action=icc-gg-sign-in-openid-connect-backchannel-logout`.
- The WooCommerce integration is hook-based and was tested with stubs, not a live
  WooCommerce storefront; checkout block rendering and theme CSS should be checked in a browser.
- Existing saved sites default to Password Login "Allowed for everyone", WooCommerce "Do not add"
  and Back-Channel Logout off, so behavior is unchanged until enabled.
