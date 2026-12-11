# Bundled PHP libraries (non-Composer / TER)

TYPO3 classic (non-Composer) installs do not resolve Packagist dependencies.
Copies under this tree are registered via `ext_emconf.php` autoload so runtime
features that need them still work when the extension is installed from TER.

Composer installs use the packages declared in `composer.json` instead; do not
add these paths to `composer.json` autoload (avoids duplicate class maps).

| Path | Upstream | Purpose |
|------|----------|---------|
| `firebase/php-jwt` | [firebase/php-jwt](https://github.com/firebase/php-jwt) `^6.0` (vendored `6.11.1`) | CKEditor Cloud JWT in `TokenGenerateMiddleware` |
