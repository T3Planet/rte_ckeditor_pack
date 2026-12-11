<?php

declare(strict_types=1);

/**
 * Rector skeleton for rte_ckeditor_pack.
 *
 * Requires rector/rector (+ optionally ssch/typo3-rector) as require-dev.
 * Invoked via Build/Scripts/runTests.sh -s rector.
 */

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;
use Rector\ValueObject\PhpVersion;

$rectorConfig = RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/../../Classes',
    ])
    ->withSkip([
        __DIR__ . '/../../Resources/Public/Contrib',
        __DIR__ . '/../../Resources/Public/Contrib-12',
        __DIR__ . '/../../.Build',
        __DIR__ . '/../../vendor',
        __DIR__ . '/../../node_modules',
    ])
    ->withPhpVersion(PhpVersion::PHP_81)
    ->withSets([
        SetList::CODE_QUALITY,
        LevelSetList::UP_TO_PHP_81,
    ]);

// Optional TYPO3 sets when ssch/typo3-rector is installed.
if (class_exists(\Ssch\TYPO3Rector\Set\Typo3SetList::class)) {
    $rectorConfig->withSets([
        \Ssch\TYPO3Rector\Set\Typo3SetList::CODE_QUALITY,
        \Ssch\TYPO3Rector\Set\Typo3SetList::GENERAL,
    ]);
}

return $rectorConfig;
