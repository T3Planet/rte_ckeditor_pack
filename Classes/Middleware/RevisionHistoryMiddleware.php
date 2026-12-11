<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use T3Planet\RteCkeditorPack\Domain\Repository\RevisionHistoryRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class RevisionHistoryMiddleware implements MiddlewareInterface
{
    use BackendUserAuthTrait;

    private ResponseFactoryInterface $responseFactory;

    private int $currentUser = 0;

    protected RevisionHistoryRepository $revisionHistoryRepository;

    public function __construct(ResponseFactoryInterface $responseFactory)
    {
        $this->responseFactory = $responseFactory;
        $this->revisionHistoryRepository = GeneralUtility::makeInstance(RevisionHistoryRepository::class);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!str_contains($request->getRequestTarget(), '/ckeditor-premium/revisions/update/')) {
            return $handler->handle($request);
        }

        $this->currentUser = $this->resolveBackendUserId();
        if (!$this->hasBackendUser($this->currentUser)) {
            return $this->jsonAuthError($this->responseFactory);
        }

        return $this->addUpdateSuggestion($request);
    }

    private function addUpdateSuggestion(ServerRequestInterface $request): ResponseInterface
    {
        $paramsJson = $request->getParsedBody();
        if (!is_array($paramsJson)) {
            $paramsJson = [];
        }
        $revisionsDataRaw = $paramsJson['revisionsData'] ?? '[]';
        $revisionsData = is_string($revisionsDataRaw) ? json_decode($revisionsDataRaw, true) : $revisionsDataRaw;
        if (!is_array($revisionsData)) {
            $revisionsData = [];
        }
        $contentId = (string)($paramsJson['contentId'] ?? '');
        $createdAt = time();
        $authorsJson = json_encode([(string)$this->currentUser], JSON_THROW_ON_ERROR);
        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        if ($revisionsData) {
            foreach ($revisionsData as $params) {
                if (!is_array($params) || empty($params['id'])) {
                    continue;
                }
                $name = !empty($params['name']) ? (string)$params['name'] : 'Save Content';
                $exist = $this->revisionHistoryRepository->checkExisting((string)$params['id']);
                if ($exist) {
                    // Don't update existing revisions - they should be immutable
                    // Only update if name changed (metadata update)
                    if ($exist['name'] !== $name) {
                        $data = [
                            'id' => $exist['id'],
                            'name' => $name,
                            'created_at' => $exist['created_at'],
                            'attributes' => null,
                            'diff_data' => $exist['diff_data'],
                            'content_id' => $exist['content_id'],
                            'authors' => $exist['authors'],
                            'previous_version' => $exist['previous_version'],
                            'current_version' => $exist['current_version'],
                        ];
                        $this->revisionHistoryRepository->updateRevisions((string)$params['id'], $data);
                    }
                } else {
                    // Encode diffData for database storage
                    $diffData = $params['diffData'] ?? null;
                    if (is_string($diffData)) {
                        $decoded = json_decode($diffData, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $diffData = $decoded;
                        } else {
                            $diffData = null;
                        }
                    }

                    // Only save non-empty diffData, otherwise save null
                    if ($diffData !== null && ((is_array($diffData) && count($diffData) > 0) || is_object($diffData))) {
                        $encodedDiffData = json_encode($diffData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        if ($encodedDiffData === false) {
                            $encodedDiffData = null;
                        }
                    } else {
                        $encodedDiffData = null;
                    }

                    $data = [
                        'id' => $params['id'],
                        'name' => $name,
                        'created_at' => $createdAt,
                        'attributes' => null,
                        'diff_data' => $encodedDiffData,
                        'content_id' => $contentId,
                        'authors' => $authorsJson,
                        'previous_version' => $params['fromVersion'] ?? null,
                        'current_version' => $params['toVersion'] ?? null,
                    ];
                    $this->revisionHistoryRepository->saveRevision($data);
                }
            }
        }
        if (!$revisionsData) {
            $response->getBody()->write(json_encode([], JSON_THROW_ON_ERROR));
        } else {
            $response->getBody()->write(json_encode($revisionsData, JSON_THROW_ON_ERROR));
        }

        return $response;
    }
}
