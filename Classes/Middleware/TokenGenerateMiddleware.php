<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Middleware;

use Firebase\JWT\JWT;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use T3Planet\RteCkeditorPack\Configuration\SettingConfigurationHandler;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class TokenGenerateMiddleware implements MiddlewareInterface
{
    use BackendUserAuthTrait;

    public const ALGORITHM = 'HS512';

    private ResponseFactoryInterface $responseFactory;

    private int $currentUser = 0;

    private ?SettingConfigurationHandler $settingsConfigHandler = null;

    public function __construct(ResponseFactoryInterface $responseFactory)
    {
        $this->responseFactory = $responseFactory;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!str_contains($request->getRequestTarget(), '/ckeditor5-premium/token')) {
            return $handler->handle($request);
        }

        $this->currentUser = $this->resolveBackendUserId();
        if (!$this->hasBackendUser($this->currentUser)) {
            return $this->jsonAuthError($this->responseFactory);
        }

        $this->settingsConfigHandler = GeneralUtility::makeInstance(SettingConfigurationHandler::class);
        $channelId = $this->resolveChannelId($request);
        $token = $this->getToken($channelId);
        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/text; charset=utf-8');
        $response->getBody()->write($token);

        return $response;
    }

    /**
     * Prefer an explicit channel from the request (RealtimeAdapter appends channelId).
     * Never issue collaboration['*'] — scoped channel or no collaboration claim.
     */
    private function resolveChannelId(ServerRequestInterface $request): ?string
    {
        $query = $request->getQueryParams();
        $body = $request->getParsedBody();
        $candidates = [
            $query['channelId'] ?? null,
            $query['channel'] ?? null,
            is_array($body) ? ($body['channelId'] ?? null) : null,
            is_array($body) ? ($body['channel'] ?? null) : null,
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') {
                continue;
            }
            // Collaboration channel IDs are generated as ckdoc-* (see ChannelIdUtility).
            if (preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    private function getToken(?string $channelId): string
    {
        $payload = [
            'aud' => $this->settingsConfigHandler->getEnvironmentId(),
            'iat' => time(),
            'sub' => (string)$this->currentUser,
            'user' => $this->getUserData(),
        ];

        // Scoped collaboration ACL only — never wildcard writer.
        // Non-RTC Cloud features (Import Word, etc.) still get a valid user token.
        if ($channelId !== null) {
            $payload['auth'] = [
                'collaboration' => [
                    $channelId => [
                        'role' => 'writer',
                    ],
                ],
            ];
        }

        return JWT::encode($payload, $this->settingsConfigHandler->getAccessKey(), static::ALGORITHM);
    }

    protected function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getUserData(): array
    {
        $account = $this->getBackendUser()->user ?? [];
        $data = [
            'name' => !empty($account['realName']) ? (string)$account['realName'] : (string)($account['username'] ?? ''),
        ];

        if (!empty($account['email'])) {
            $data['email'] = (string)$account['email'];
        }

        if (!empty($account['avatar']) && !empty($account['uid'])) {
            $fileRepository = GeneralUtility::makeInstance(FileRepository::class);
            $fileObjects = $fileRepository->findByRelation('be_users', 'avatar', (int)$account['uid']);
            if ($fileObjects && $fileObjects[0]->getPublicUrl()) {
                $data['avatar'] = $this->settingsConfigHandler->getBaseUrl() . '/' . $fileObjects[0]->getPublicUrl();
            }
        }

        return $data;
    }
}
