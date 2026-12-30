.. include:: ../Includes.txt

.. _updateversion:

==========
Updating
==========

If you are updating the CKEditor Pack for TYPO3 to a newer version, please review this section
carefully to ensure a smooth and safe upgrade.

Versioning
-----------

The CKEditor Pack follows the semantic versioning model.

It uses the format:  

``<major>.<minor>.<patch>``

- **Major:** Includes breaking changes  
- **Minor:** Introduces new functionality without breaking existing setups  
- **Patch:** Contains bug fixes and minor improvements without breaking changes  


Before Updating
----------------

Always back up your database and files before performing an update to avoid any data loss or compatibility issues.

Before proceeding with any update:

Review the changelog of all versions released since your current installation. This helps you understand new features, deprecations, or potential adjustments. You can find the full changelog in the documentation.

Run the update on a test or staging environment, if possible. This allows you to identify any conflicts or required configuration updates safely. Always create a full database and file backup before updating the extension. This ensures you can roll back quickly in case of unexpected issues.

After Updating to 3.4.1
-----------------------

Version 3.4.1 scopes MathML normalization to RTE output and sanitizes MathML
with a strict allow-list. Visitor-escaped page text is no longer decoded by
the frontend middleware.

* Flush all TYPO3 caches after updating.
* No database schema change is required for 3.4.1.
* Composer: ``composer update t3planet/rte-ckeditor-pack``.

After Updating to 3.4.0
-----------------------

Version 3.4.0 ships CKEditor 5 **49.1.0**, collaboration API hardening, and
dual-mode ``firebase/php-jwt`` support (Composer dependency + ``Libraries/``
for TER).

* Flush caches after updating.
* Composer: ensure ``firebase/php-jwt`` is present
  (``composer update t3planet/rte-ckeditor-pack``).
* TER / classic: no extra PHP library install is required.
* Pack Cloud secrets (access key / environment ID) are administrator-only.
* No new database columns in 3.4.0. If you skip from a version older than
  3.3.0, also follow the 3.3.0 notes below.

After Updating to 3.3.0
-----------------------

Version 3.3.0 adds workspace columns to the preset, feature, toolbar group and comment tables. After updating the files, run **Analyze Database Structure** (Admin Tools > Maintenance) or:

.. code-block:: bash

   vendor/bin/typo3 database:updateschema

No upgrade wizard is required.
