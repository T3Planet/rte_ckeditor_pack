# Changelog

## 3.4.1 - 2026-12-30

- [SECURITY] Scope MathML normalization to RTE and enforce allow-list
- [SECURITY] Fix MathML regressions and scope embed decoding to RTE
- [BUGFIX] Strip collaboration markers in RTE before htmlSanitize

## 3.4.0 - 2026-12-10

- [TASK] Updated CKEditor 5 from 48.5.2 to 49.1.0
- [SECURITY] Harden collaboration APIs and Cloud JWT handling
- [BUGFIX] Block SourceEditingEnhanced with RealTimeCollaboration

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
