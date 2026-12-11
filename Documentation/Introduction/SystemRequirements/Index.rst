.. include:: ../Includes.txt

.. _systemrequirements:

System Requirements
====================

To ensure the CKEditor Pack for TYPO3 works smoothly and without compatibility issues, your
server environment must meet the following minimum requirements:

- **PHP Version: 8.1.0 - 8.5.99**

- **TYPO3 version: v12.4.25 - v14.3.x**

- **Installation mode:** Composer **or** classic Extension Manager / TER.
  CKEditor Cloud JWT uses ``firebase/php-jwt`` (Composer dependency, or the
  bundled copy under ``Libraries/`` for non-Composer installs).

- **Visual Editor (optional):** TYPO3 v13.0 or newer with the ``visual_editor`` system
  extension for page-based inline editing support
