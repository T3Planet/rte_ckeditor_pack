.. include:: ../Includes.txt

.. _changelog-3.4.1:

===========================
3.4.1  30 December 2026
===========================

Here is the list of features and updates introduced in this release: ::

 30-12-2026 [SECURITY] Scope MathML normalization to RTE and enforce allow-list
 30-12-2026 [SECURITY] Fix MathML regressions and scope embed decoding to RTE
 30-12-2026 [BUGFIX] Strip collaboration markers in RTE before htmlSanitize
 30-12-2026 [RELEASE] Released v3.4.1 stable version

Upgrade notes
=============

* Flush all TYPO3 caches after updating so frontend pages are rendered with the
  scoped MathML sanitizer.
* No database schema change is required for 3.4.1.
* Composer projects: run ``composer update t3planet/rte-ckeditor-pack``.
