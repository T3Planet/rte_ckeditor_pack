# Changelog

## 3.4.0 - 2026-12-10

- [TASK] Update the shared CKEditor 5 build (Resources/Public/Contrib, TYPO3 13.4/14.3) from 48.5.2 to 49.1.0 (CKEditor major update).
- [SECURITY] Require backend authentication on collaboration middlewares; scope Cloud JWTs by channel; lock settings secrets to admins; harden token URL / iframe / SSRF and sanitize paths.
- [BUGFIX] Vendor `firebase/php-jwt` under `Libraries/` and register it in `ext_emconf.php` so Cloud JWT works for non-Composer / TER installs (Composer still uses Packagist).
- [BUGFIX] Block SourceEditingEnhanced with RealTimeCollaboration (strip importModules/toolbar, Pack mutual exclusion, RealtimeAdapter guard).
- [TASK] Align CGL tooling and middleware naming; declare `firebase/php-jwt` in `composer.json` for Composer mode.
- [DOC] Document Composer and TER install paths, system requirements for JWT, and 3.4.0 release / upgrade notes.

## 3.3.0 - 2026-12-07

- [FEATURE] Math equations support (MathType / MathML)
- [FEATURE] Restricted editing mode
- [FEATURE] Workspace draft support for presets, features, toolbar groups and comments
- [FEATURE] Approved rebuild path for the shared CKEditor Contrib build
- [TASK] Update CKEditor 5 from 47.6.2 to 48.5.2
- [TASK] Realtime collaboration and comments work with TYPO3 workspaces
- [TASK] DataHandler operations require an authenticated backend user
- [BUGFIX] Editor loads when WProofreader is enabled without configuration
- [BUGFIX] Frontend MathML renderer no longer corrupts Wiris data-mathml attributes
- [BUGFIX] No duplicate preset rows for the same preset key
- [BUGFIX] Fullscreen mode no longer throws an unexpected error in FormEngine
- [BUGFIX] Toolbar item name popovers close after a drag and when the pointer leaves
