<?php

declare(strict_types=1);

use T3Planet\RteCkeditorPack\Middleware\CommentThreadMiddleware;
use T3Planet\RteCkeditorPack\Middleware\ParsedHtmlForFrontendMiddleware;
use T3Planet\RteCkeditorPack\Middleware\RevisionHistoryMiddleware;
use T3Planet\RteCkeditorPack\Middleware\SuggestionsMiddleware;
use T3Planet\RteCkeditorPack\Middleware\TokenGenerateMiddleware;
use T3Planet\RteCkeditorPack\Middleware\VisualEditorStylesMiddleware;

return [
    'frontend' => [
        // Non-RTC Comments adapter calls /comments* on the site host (not /typo3/ajax).
        // Must run after FE backend-user auth so Visual Editor sessions are recognized.
        't3planet/threadcomment' => [
            'target' => CommentThreadMiddleware::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
        't3planet/parsedcommenthtml' => [
            'target' => ParsedHtmlForFrontendMiddleware::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        // After FE backend-user auth so Visual Editor sessions are recognized (v13+).
        't3planet/visual-editor-styles' => [
            'target' => VisualEditorStylesMiddleware::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        // After FE backend-user auth so Visual Editor / FormEngine sessions are recognized.
        't3planet/token/generate' => [
            'target' => TokenGenerateMiddleware::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
        't3planet/ckeditor-premium/suggestion' => [
            'target' => SuggestionsMiddleware::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
        't3planet/ckeditor-premium/revision-history' => [
            'target' => RevisionHistoryMiddleware::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
    'backend' => [
        't3planet/threadcomment' => [
            'target' => CommentThreadMiddleware::class,
            'after' => [
                'typo3/cms-backend/authentication',
            ],
        ],
    ],
];
