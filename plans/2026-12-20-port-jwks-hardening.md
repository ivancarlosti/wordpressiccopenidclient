# Port JWKS hardening and client wrapper fixes from upstream

## Context

Upstream `oidc-wp/openid-connect-generic` shipped five fixes in December 2026:

- `3017aa8917` — keep JWKS keys working when the endpoint fails (#744);
- `7e69814d72` — skip JWKS keys that can't verify signatures (#742);
- `6c43107afe` — fix JWKS edge cases found in the release review (#746);
- `6e8f4e4905` — format a list claim as its first value (#741);
- `0fdaf22e07` — keep a working refresh token when the refresh response omits it (#406).

This repository is a derivative copy with renamed classes, files, text domain
and hooks, plus local customizations (`http_get()` internal-network support,
custom claim validation, settings save flow). The three JWKS commits build on
each other and on the single-key-without-`kid` rule, which the fork did not have,
so they were ported together.

## Decisions

| Upstream | Decision | Notes |
|---|---|---|
| `6c43107afe` | ADAPT | Port validator edge cases (malformed entries, `notoptions` reload, 60s no-keys retry, `Throwable` catches, settings-save retry reset) to renamed files; skip the `link_unverified_users` test because this fork has no such setting. |
| `3017aa8917` | ADAPT | Port persisted JWKS state, last-good keys, `Cache-Control: max-age`, unknown-`kid` refetch, retry backoff, `Retry-After`, failure logging and legacy transient migration. Keep local `http_get()` and class/text-domain names; add a UTF-8-safe fallback when `mbstring` is unavailable. |
| `7e69814d72` | ADAPT | Port per-key parsing that skips encryption/unsupported keys, key-type-aware algorithm enrichment (needed for the algorithm-confusion protection), `get_jwt_header_kid()` and the single usable-key rule. |
| `6e8f4e4905` | ADAPT | Apply list-claim first-value formatting in the renamed client wrapper. |
| `0fdaf22e07` | ADAPT | Return before overwriting the stored refresh token when the response has no non-empty `refresh_token`. |

## Files

- `includes/icc-gg-sign-in-openid-connect-jwt-validator.php`
- `includes/icc-gg-sign-in-openid-connect-settings-page.php`
- `includes/icc-gg-sign-in-openid-connect-client-wrapper.php`
- `icc-gg-sign-in-openid-connect.php`
- `languages/…` (new/changed strings, compiled catalogs)
- `tests/jwt-validator.php`, `tests/client-wrapper.php`
- `docs/testing.md`

## Validation

- `find . -name '*.php' -not -path './vendor/*' -exec php -l {} \;`
- `php tests/jwt-validator.php`
- `php tests/client-wrapper.php`
- `php tests/get-redirect-to.php`
- `sh tests/validate-plugin-layout.sh`
- `sh tests/build-translations.sh --check-pot`

## Risks

- The fork has no `link_unverified_users` opt-in, so enabling `link_existing_users`
  with a list-claim email format can link an existing account by the first list
  value, matching the existing string-claim behavior.
- JWKS keys are now stored in the non-autoloaded option
  `openid_connect_generic_jwks_<md5>` instead of the old transient; legacy
  transient entries migrate on first login and are deleted.
- The standalone harnesses stub WordPress, not the full WP runtime; browser
  login against Keycloak still needs a manual check after deployment.
