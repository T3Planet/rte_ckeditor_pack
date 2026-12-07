.. include:: ../Includes.txt

.. _changelog-3.3.0:

===========================
3.3.0  07 December 2026
===========================

Here is the list of features and updates introduced in this release: ::

 07-12-2026 [FEATURE] Math equations support (MathType / MathML)
 07-12-2026 [FEATURE] Restricted editing mode
 07-12-2026 [FEATURE] Workspace draft support for presets, features, toolbar groups and comments
 07-12-2026 [FEATURE] Approved rebuild path for the shared CKEditor Contrib build
 07-12-2026 [TASK] Updated CKEditor 5 from 47.6.2 to 48.5.2
 07-12-2026 [TASK] Realtime collaboration and comments work with TYPO3 workspaces
 07-12-2026 [TASK] Improved MathML handling and editor style and dark mode CSS
 07-12-2026 [TASK] DataHandler operations require an authenticated backend user
 07-12-2026 [BUGFIX] Editor loads when WProofreader is enabled without configuration
 07-12-2026 [BUGFIX] Frontend MathML renderer no longer corrupts Wiris data-mathml attributes
 07-12-2026 [BUGFIX] No duplicate preset rows for the same preset key
 07-12-2026 [BUGFIX] Fullscreen mode no longer throws an unexpected error in FormEngine
 07-12-2026 [BUGFIX] Toolbar item name popovers close after a drag and when the pointer leaves
 07-12-2026 [RELEASE] Released v3.3.0 minor version

Upgrade notes
=============

Run **Analyze Database Structure** (Admin Tools > Maintenance) or
``vendor/bin/typo3 database:updateschema`` after updating. New workspace columns
are added to the preset, feature, toolbar group and comment tables. No upgrade
wizard is required.
