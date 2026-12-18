<?php

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolve backend user identity per request (never in constructors).
 * FE Visual Editor authenticates after middleware construction; shared DI
 * would otherwise keep currentUser=0 and reject legitimate writes.
 */
trait BackendUserAuthTrait
{
    private function resolveBackendUserId(): int
    {
        try {
            $context = GeneralUtility::makeInstance(Context::class);
            $userId = (int)$context->getPropertyFromAspect('backend.user', 'id');
            if ($userId > 0) {
                return $userId;
            }
        } catch (AspectNotFoundException) {
            // Fall through to $GLOBALS['BE_USER']
        }

        return (int)($GLOBALS['BE_USER']->user['uid'] ?? 0);
    }

    private function hasBackendUser(int $userId): bool
    {
        return $userId > 0;
    }

    private function jsonAuthError(ResponseFactoryInterface $responseFactory, string $message = 'Backend authentication required', int $status = 401): ResponseInterface
    {
        $response = $responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode([
            'error' => true,
            'status' => 'error',
            'message' => $message,
        ], JSON_THROW_ON_ERROR));

        return $response;
    }
}
