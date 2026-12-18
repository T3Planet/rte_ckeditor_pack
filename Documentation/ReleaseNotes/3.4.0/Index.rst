.. include:: ../Includes.txt

.. _changelog-3.4.0:

===========================
3.4.0  10 December 2026
===========================

Here is the list of features and updates introduced in this release: ::

 10-12-2026 [TASK] Updated CKEditor 5 from 48.5.2 to 49.1.0
 10-12-2026 [SECURITY] Harden collaboration APIs and Cloud JWT handling
 10-12-2026 [BUGFIX] Block SourceEditingEnhanced with RealTimeCollaboration
 10-12-2026 [RELEASE] Released v3.4.0 stable version

Upgrade notes
=============

* No database schema change is required for 3.4.0 itself. If you are upgrading
  from before 3.3.0, still apply the 3.3.0 workspace column update
  (``database:updateschema``).
* Composer projects: run ``composer update t3planet/rte-ckeditor-pack`` so
  ``firebase/php-jwt`` is installed when missing.
* TER / Extension Manager installs: Cloud JWT works out of the box via the
  bundled ``Libraries/firebase/php-jwt`` copy — no extra PHP package step.
* CKEditor Cloud access key / environment ID in Pack settings can be changed
  only by administrators.
