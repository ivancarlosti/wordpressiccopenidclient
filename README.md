# ICC.gg Sign-In for OpenID Connect

A WordPress plugin that provides SSO (Single Sign-On) authentication against an OpenID Connect OAuth2 Identity Provider using Authorization Code Flow.

<!-- buttons -->
[![Stars](https://img.shields.io/github/stars/ivancarlosti/wordpressiccopenidclient?label=⭐%20Stars&color=gold&style=flat)](https://github.com/ivancarlosti/wordpressiccopenidclient/stargazers)
[![Watchers](https://img.shields.io/github/watchers/ivancarlosti/wordpressiccopenidclient?label=Watchers&style=flat&color=red)](https://github.com/sponsors/ivancarlosti)
[![Forks](https://img.shields.io/github/forks/ivancarlosti/wordpressiccopenidclient?label=Forks&style=flat&color=ff69b4)](https://github.com/sponsors/ivancarlosti)
[![Downloads](https://img.shields.io/github/downloads/ivancarlosti/wordpressiccopenidclient/total?label=Downloads&color=success)](https://github.com/ivancarlosti/wordpressiccopenidclient/releases)
[![GitHub commit activity](https://img.shields.io/github/commit-activity/m/ivancarlosti/wordpressiccopenidclient?label=Activity)](https://github.com/ivancarlosti/wordpressiccopenidclient/pulse)
[![GitHub Issues](https://img.shields.io/github/issues/ivancarlosti/wordpressiccopenidclient?label=Issues&color=orange)](https://github.com/ivancarlosti/wordpressiccopenidclient/issues)  
[![License](https://img.shields.io/github/license/ivancarlosti/wordpressiccopenidclient?label=License)](LICENSE)
[![GitHub last commit](https://img.shields.io/github/last-commit/ivancarlosti/wordpressiccopenidclient?label=Last%20Commit)](https://github.com/ivancarlosti/wordpressiccopenidclient/commits)
[![Security](https://img.shields.io/badge/Security-View%20Here-purple)](https://github.com/ivancarlosti/wordpressiccopenidclient/security)
[![Code of Conduct](https://img.shields.io/badge/Code%20of%20Conduct-2.1-4baaaa)](https://github.com/ivancarlosti/wordpressiccopenidclient?tab=coc-ov-file)
<!-- endbuttons -->

## Features

- **Auto Login (SSO)** — Automatically redirect users to the Identity Provider for authentication
- **Login Button** — Add a "Login with OpenID Connect" button to the WordPress login form
- **Button-Only Login Mode** — Show the OpenID Connect button while hiding the WordPress username/password form
- **Login Button Logo** — Upload a logo from the WordPress media library to display before the button text
- **JWT Signature Verification** — JWKS-based JWT validation to prevent token forgery
- **User Auto-Creation** — Automatically create WordPress users from IDP claims
- **Link Existing Users** — Link existing WordPress accounts to IDP identities
- **Email Domain Restriction** 🔒 — Restrict login to specific email domains (e.g., `company.com`) or full email addresses (e.g., `specificuser@gmail.com`). Leave empty to allow all
- **Token Refresh** — Automatic access token refresh for supported IDPs
- **End Session Support** — Redirect to IDP logout endpoint on WordPress logout
- **Back-Channel Logout** — End WordPress sessions when the IDP ends its session, with signed logout tokens and replay protection
- **Password Login Control** — Block password logins and resets for users linked to the IDP or for roles other than the allowed ones (Application Passwords still work)
- **WooCommerce Login** — Add the login button to WooCommerce login forms, or auto-login on My Account; WooCommerce logout also ends the IDP session
- **Discovery Document Import** — Auto-populate settings from `.well-known/openid-configuration`
- **Shortcodes** — `[icc_gg_sign_in_openid_connect_login_button]` and `[icc_gg_sign_in_openid_connect_auth_url]`
- **Bundled Translations & RTL** — English, Portuguese (Brazil), Spanish (Mexico), French, Simplified Chinese, Hindi and Arabic catalogs ship with the plugin, with right-to-left rendering for Arabic

## Requirements

- WordPress 5.0+
- PHP 8.2+
- An OpenID Connect Identity Provider (Keycloak, Auth0, Okta, Azure AD, Google, etc.)

## Installation

1. Download the plugin or clone this repository into `/wp-content/plugins/`
2. Activate the plugin through the WordPress admin panel
3. Go to **Settings > OpenID Connect** to configure

## Updating

The plugin updates itself from [GitHub Releases](https://github.com/ivancarlosti/wordpressiccopenidclient/releases):

1. Open **Plugins → Installed Plugins** and click **Check for updates** in the plugin row (the same link is in the settings page footer). It performs a real, forced request to the GitHub API — the 12 hour release cache is bypassed, so the answer is fresh.
2. The result is reported in a notice: a newer release offers **Update now** (the native WordPress upgrader) plus a link to the release notes, otherwise the plugin confirms you are already running the latest version.
3. Nothing else changes: updates also show up in **Dashboard → Updates**, work with `wp plugin update icc-gg-sign-in-openid-connect` and can be applied automatically by WordPress cron.
4. Use the `icc-gg-sign-in-openid-connect.zip` asset when updating by hand — its root folder is the plugin folder, so it replaces the current copy. The other archives attached to a release (`wordpressiccopenidclient-<version>.zip`, the generated source archive) unpack several top level entries and fail with *"The package contains more than one folder."*

When GitHub cannot be reached the last known answer is kept, retries are throttled for one hour, and the updater never breaks the Plugins screen. See [`docs/updates.md`](docs/updates.md) for the full flow.

## Translations

The plugin loads its own catalogs from `languages/` — no language pack is needed. Set **Settings → General → Site Language** (or a user's profile language) and the settings page, the login button and the admin notices follow:

| Locale | Language | Direction |
|---|---|---|
| `en_US` | English (fallback) | LTR |
| `pt_BR` | Portuguese (Brazil) | LTR |
| `es_MX` | Spanish (Mexico) | LTR |
| `fr_FR` | French | LTR |
| `zh_CN` | Simplified Chinese | LTR |
| `hi_IN` | Hindi | LTR |
| `ar` | Arabic (`ar_SA`, `ar_EG` and other variants) | **RTL** |

Every English variant (`en_GB`, `en_CA`, …) falls back to `en_US`, and every Arabic variant uses the
Arabic catalog. For right-to-left locales the plugin sets `dir="rtl"`, adds the `rtl` admin/login
body class and loads `css/styles-admin-rtl.css` for the settings page plus `css/styles-login-rtl.css`
on the login screen.

**Translating or updating a catalog:** the `.po` files are plain gettext, so `msgmerge`/`msgfmt` or
any PO editor (Poedit, Weblate) works. Rebuild and validate the compiled `.mo` files with:

```bash
sh tests/build-translations.sh              # compiles and checks every catalog
sh tests/build-translations.sh --check-pot  # also verifies the .pot matches the source strings
```

See [`docs/i18n.md`](docs/i18n.md) for the loading logic, the locale mapping and the translator rules.

## Quick Setup

Use the **Discovery Document Import** feature on the settings page:

1. Enter your IDP's discovery URL (e.g., `https://your-idp.com/.well-known/openid-configuration`)
2. Click **Load Configuration**
3. Fill in your **Client ID** and **Client Secret**
4. Click **Save Changes**

Supported IDPs:
- Auth0: `https://{tenant}.{region}.auth0.com/.well-known/openid-configuration`
- Keycloak: `https://{domain}/realms/{realm}/.well-known/openid-configuration`
- Okta: `https://{domain}/.well-known/openid-configuration`
- Azure AD: `https://login.microsoftonline.com/{tenant}/v2.0/.well-known/openid-configuration`
- Google: `https://accounts.google.com/.well-known/openid-configuration`

## Configuration Reference

### OAuth Client Settings

| Setting | Description |
|---|---|
| **Login Type** | Button on the login form, auto SSO redirect, or button-only (no password form) |
| **Login Button Text** | Custom text for the OpenID Connect login button |
| **Login Button Logo** | Optional logo from the media library shown before the button text |
| **WooCommerce Login** | Do not add, add the button to the top/bottom of WooCommerce login forms, or auto-login on My Account |
| **Client ID** | The ID your client is recognized as by the Identity Provider |
| **Client Secret** | The secret key the IDP expects from your client |
| **Scope** | Space-separated list of scopes (e.g., `openid profile email`) |
| **Login Endpoint URL** | The authorization endpoint of your IDP |
| **Token Validation Endpoint URL** | The token endpoint of your IDP |
| **Userinfo Endpoint URL** | The user information endpoint |
| **End Session Endpoint URL** | The logout endpoint (optional) |
| **JWKS URI** | JWKS endpoint for JWT signature verification (**strongly recommended**) |
| **Issuer** | IDP issuer URL for JWT validation (auto-derived if not set) |

### Authorization Settings

| Setting | Description |
|---|---|
| **Password Login** | Allow password logins for everyone, block users linked to the IDP, or block everyone except the selected roles |
| **Roles Allowed to Use a Password** | Roles that may still use a password when Password Login is set to "Blocked except for the roles below"; roles added later are blocked until ticked |

### User Settings

| Setting | Description |
|---|---|
| **Email Domain Restriction** 🔒 | Space-separated list of allowed email domains (e.g., `company.com`) or full email addresses (e.g., `specificuser@gmail.com`). Leave empty to allow all |
| **Link Existing Users** | Match IDP identities to existing WordPress accounts by email |
| **Create user if does not exist** | Auto-create new WordPress users on first login |
| **Redirect Back to Origin Page** | Return users to the page they were on before login |
| **Back-Channel Logout** | End the matching WordPress session(s) when the IDP sends a signed logout token to `admin-ajax.php?action=icc-gg-sign-in-openid-connect-backchannel-logout` |

### Environment Variables / Constants

All settings can be defined as PHP constants for added security and CI/CD support:

```php
define( 'OIDC_CLIENT_ID', 'your-client-id' );
define( 'OIDC_CLIENT_SECRET', 'your-client-secret' );
define( 'OIDC_ENDPOINT_LOGIN_URL', 'https://idp.example.com/auth' );
define( 'OIDC_ENDPOINT_TOKEN_URL', 'https://idp.example.com/token' );
define( 'OIDC_ENDPOINT_USERINFO_URL', 'https://idp.example.com/userinfo' );
define( 'OIDC_ENDPOINT_LOGOUT_URL', 'https://idp.example.com/logout' );
define( 'OIDC_ENDPOINT_JWKS_URL', 'https://idp.example.com/certs' );
define( 'OIDC_CLIENT_SCOPE', 'openid profile email' );
define( 'OIDC_LOGIN_TYPE', 'button' );
define( 'OIDC_WOOCOMMERCE_LOGIN', '' ); // '', 'start', 'end' or 'auto'
define( 'OIDC_PASSWORD_LOGIN', '' ); // '', 'linked' or 'roles'
define( 'OIDC_PASSWORD_LOGIN_ROLES', array( 'subscriber', 'customer' ) );
define( 'OIDC_BACKCHANNEL_LOGOUT', false );
define( 'OIDC_EMAIL_DOMAIN_RESTRICTION', 'company.com specificuser@gmail.com partner.org' );
define( 'OIDC_CREATE_IF_DOES_NOT_EXIST', true );
define( 'OIDC_LINK_EXISTING_USERS', true );
define( 'OIDC_ENFORCE_PRIVACY', false );
define( 'OIDC_REDIRECT_ON_LOGOUT', true );
define( 'OIDC_REDIRECT_USER_BACK', false );
define( 'OIDC_ENABLE_LOGGING', false );
define( 'OIDC_LOG_LIMIT', 1000 );
```

## Redirect URI

The default redirect URI registered with your IDP should be:

```
https://your-site.com/wp-admin/admin-ajax.php?action=icc-gg-sign-in-openid-connect-authorize
```

If your IDP doesn't support query strings in redirect URIs, enable **Alternate Redirect URI** in settings to use:

```
https://your-site.com/icc-gg-sign-in-openid-connect-authorize
```

## Hooks & Filters

The plugin provides many hooks for customization. See the main plugin file for the complete list including:

- `icc_gg_sign_in_openid_connect_user_login_test` — Control whether a user can log in based on their claim
- `icc_gg_sign_in_openid_connect_user_creation_test` — Control whether a new user can be created
- `icc_gg_sign_in_openid_connect_alter_user_claim` — Modify user claim data before user creation
- `icc_gg_sign_in_openid_connect_alter_user_data` — Modify user data before insertion
- `icc_gg_sign_in_openid_connect_login_button_text` — Customize the login button text
- `icc_gg_sign_in_openid_connect_login_button_logo_id` — Customize the login button logo attachment ID
- `icc_gg_sign_in_openid_connect_user_logged_in` — Action fired after successful login
- `icc_gg_sign_in_openid_connect_backchannel_logout` — Action fired after a back-channel logout ends a user's sessions (`$user`, `$claims`)

## Security

- JWKS-based JWT signature verification to prevent token forgery
- Back-channel logout validates the signed logout token against fresh JWKS keys, enforces the logout token claims and rejects replayed `jti` values
- Password Login does not reveal whether a supplied password was correct for a blocked account
- Cryptographically secure state generation (`random_bytes`)
- SSRF protection via `wp_safe_remote_*` by default
- SSL verification bypass restricted to local development environments only
- Nonce-protected settings forms
- Email domain restriction for access control

## User Authentication & Creation

This plugin creates and authenticates WordPress users as a technical necessity of its core function — OpenID Connect Single Sign-On. User sessions are established only after successful authentication by the configured Identity Provider. User accounts are created only when explicitly enabled by the site administrator and only after the IDP has verified the user's identity.

**Security measures protecting user login/creation:**

| Measure | Description |
|---------|-------------|
| JWT Signature Verification | All ID tokens are cryptographically verified via JWKS to prevent forgery |
| Secure State Generation | Anti-CSRF state values use `random_bytes()` to prevent code interception |
| SSRF Protection | All outbound requests use `wp_safe_remote_*()` by default |
| Core WordPress Functions | Uses `wp_create_user()`, `wp_update_user()`, `wp_signon()` — triggering all standard security plugin hooks |
| Email Domain Restriction | Administrators can restrict which email domains/addresses are allowed |
| Token Claim Validation | Validates exp, aud, iss, iat, and nonce claims on every token |
| Nonce Protection | All admin forms are protected against CSRF |

## About OpenID Connect

OpenID Connect (OIDC) is an open authentication protocol standardized by the **OpenID Foundation**. It extends the OAuth 2.0 authorization framework to provide identity verification and single sign-on capabilities. This plugin implements the OIDC Authorization Code Flow as defined in the [OpenID Connect Core 1.0 specification](https://openid.net/specs/openid-connect-core-1_0.html), enabling WordPress sites to delegate authentication to a trusted Identity Provider (IDP) rather than managing user credentials directly.

The OpenID Foundation is a non-profit international standardization organization that develops and maintains the OpenID Connect protocol and related specifications. **This plugin is an independent implementation and is not affiliated with, endorsed by, or sponsored by the OpenID Foundation.**

## Credits

**ICC.gg Sign-In for OpenID Connect** is maintained by [Ivan Carlos](https://github.com/ivancarlosti).

Based on [OpenID Connect Generic](https://github.com/oidc-wp/openid-connect-generic) by [daggerhart](https://github.com/daggerhart).

<!-- footer -->
---

## 🧑‍💻 Consulting and technical support
* For personal support and queries, please submit a new issue to have it addressed.
* For commercial related questions, please [**contact me**][ivancarlos] for consulting costs.

[cc]: https://docs.github.com/en/communities/setting-up-your-project-for-healthy-contributions/adding-a-code-of-conduct-to-your-project
[contributing]: https://docs.github.com/en/articles/setting-guidelines-for-repository-contributors
[security]: https://docs.github.com/en/code-security/getting-started/adding-a-security-policy-to-your-repository
[support]: https://docs.github.com/en/articles/adding-support-resources-to-your-project
[it]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/configuring-issue-templates-for-your-repository#configuring-the-template-chooser
[prt]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/creating-a-pull-request-template-for-your-repository
[funding]: https://docs.github.com/en/articles/displaying-a-sponsor-button-in-your-repository
[ivancarlos]: https://ivancarlos.me
