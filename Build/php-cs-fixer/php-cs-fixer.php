<?php

declare(strict_types=1);

/**
 * PHP-CS-Fixer config for rte_ckeditor_pack (typo3/coding-standards / PER-CS).
 *
 * Used by composer scripts "cs" / "csfix".
 */

$config = \TYPO3\CodingStandards\CsFixerConfig::create();
$config->getFinder()
    ->in(dirname(__DIR__, 2))
    ->exclude([
        '.Build',
        'vendor',
        'node_modules',
    ])
    ->notPath([
        'Resources/Public/Contrib',
        'Resources/Public/Contrib-12',
    ]);

return $config;
