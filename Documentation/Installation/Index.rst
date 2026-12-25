.. include:: ../Includes.txt

.. _installation:

===========================
Installation
===========================

Requirements
============

* TYPO3 v12.4.25+, v13.4+, or v14.3+ (see :ref:`systemrequirements`).
* PHP 8.1 – 8.5.
* Composer **or** classic Extension Manager / TER install (both are supported).

Composer Setup
==============

1. Require the package in your project root:

   .. code-block:: bash

      composer require |package_name|

   For a local path package during development:

   .. code-block:: bash

      composer config repositories.rte_ckeditor_pack path packages/rte_ckeditor_pack
      composer require |package_name|:@dev

2. Flush caches after installation:

   .. code-block:: bash

      ./vendor/bin/typo3 cache:flush

Composer resolves ``firebase/php-jwt`` automatically. That library is required
for CKEditor Cloud JWT token generation (realtime / premium Cloud features).

Non-Composer / TER Setup
========================

1. Install ``|extension_key|`` from the Extension Manager (TER) or upload the
   zip / t3x from https://extensions.typo3.org/extension/rte_ckeditor_pack/
2. Activate the extension and flush caches.

Non-Composer installs do not use Packagist. Cloud JWT support still works
because ``firebase/php-jwt`` is shipped under ``Libraries/firebase/php-jwt`` and
registered in ``ext_emconf.php`` autoload. No extra PHP package install is
needed for TER sites.

Activate the Extension
======================

* Log in to the TYPO3 backend and open **Extensions**.
* Search for *CKEditor Pack* (``|extension_key|``) and activate it if it is not
  already enabled.
* Confirm that the module is available under **Admin Tools** / **RTE CKEditor**.

Add TypoScript or Site Set
==========================

The extension ships TypoScript setup that provides the frontend image and
link rendering for RTE content. Include it through one of the following
integration methods.

Sanitized MathML and allow-listed embed rendering for RTE content (:typoscript:`lib.parseFunc_RTE`)
is enabled automatically, even when this TypoScript or site set is not
included. The site set or static template is still required for the RTE
image and link rendering.

Via Site Set (recommended for TYPO3 v13.1+)
-------------------------------------------

Include the site set ``t3planet/rte-ckeditor-pack`` (label: *EXT:rte_ckeditor_pack :: Frontend*)
in your site configuration:

.. code-block:: yaml

   # config/sites/my-site/config.yaml
   dependencies:
     - t3planet/rte-ckeditor-pack

If your project uses a custom site package, you can also add the dependency in
your site set's configuration:

.. code-block:: yaml

   # EXT:my_site_package/Configuration/Sets/MySite/config.yaml
   dependencies:
     - t3planet/rte-ckeditor-pack

The site set automatically loads the packaged TypoScript setup.

Via TypoScript
--------------

Alternatively, import the setup globally via your site package:

.. code-block:: typoscript

   @import 'EXT:|extension_key|/Configuration/TypoScript/setup.typoscript'

Database Schema
===============

Apply the Database Compare (``Install Tool`` or TYPO3 CLI) to create the
domain models that store toolbar groups, configuration items, and revision
metadata:

.. code-block:: bash

   ./vendor/bin/typo3 database:updateschema

Post-Install Checklist
======================

* Verify backend modules render without errors.
* Ensure CKEditor instances pick up the packaged presets.
* Check browser console to confirm JavaScript modules from
  ``EXT:|extension_key|/Resources/Public/JavaScript`` load correctly.
* If you use CKEditor Cloud (license / environment / access key in Pack
  settings), confirm token requests succeed for a logged-in backend user.
  Settings secrets are editable by administrators only.
