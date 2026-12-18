<?php

declare(strict_types=1);

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3Planet\RteCkeditorPack\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

class FormatValueViewHelper extends AbstractViewHelper
{
    protected $escapeChildren = false;

    protected $escapeOutput = true;

    public function initializeArguments(): void
    {
        $this->registerArgument(
            'input',
            'mixed',
            'return string',
            true
        );

    }

    public function render(): string
    {
        $input = $this->arguments['input'] ?? null;
        if ($input === null || $input === '' || $input === false) {
            return '';
        }
        if (!is_array($input)) {
            return (string)$input;
        }

        $parts = [];
        foreach ($input as $value) {
            $parts[] = (string)$value;
        }

        // Keep trailing comma for existing Fluid consumers.
        return $parts === [] ? '' : implode(',', $parts) . ',';
    }

}
