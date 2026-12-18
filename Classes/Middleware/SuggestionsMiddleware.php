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
use T3Planet\RteCkeditorPack\Domain\Repository\SuggestionRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SuggestionsMiddleware implements MiddlewareInterface
{
    use BackendUserAuthTrait;

    private ResponseFactoryInterface $responseFactory;

    private int $currentUser = 0;

    protected SuggestionRepository $suggestionRepository;

    public function __construct(ResponseFactoryInterface $responseFactory)
    {
        $this->responseFactory = $responseFactory;
        $this->suggestionRepository = GeneralUtility::makeInstance(SuggestionRepository::class);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $target = $request->getRequestTarget();
        $isSuggestionRoute = str_contains($target, 'ckeditor_premium/suggestions/get/')
            || str_contains($target, 'ckeditor_premium/suggestions/update/')
            || $target === '/ckeditor_premium/suggestions/'
            || $target === '/ckeditor_premium/suggestions';

        if (!$isSuggestionRoute) {
            return $handler->handle($request);
        }

        $this->currentUser = $this->resolveBackendUserId();
        if (!$this->hasBackendUser($this->currentUser)) {
            return $this->jsonAuthError($this->responseFactory);
        }

        if (str_contains($target, 'ckeditor_premium/suggestions/get/')) {
            return $this->fetchAllSuggestions($request);
        }
        if (str_contains($target, 'ckeditor_premium/suggestions/update/')) {
            return $this->updateSuggestion($request);
        }

        return $this->addSuggestion($request);
    }

    private function fetchAllSuggestions(ServerRequestInterface $request): ResponseInterface
    {
        $suggestionId = (string)($request->getQueryParams()['suggestionId'] ?? '');
        $data = $suggestionId !== '' ? $this->suggestionRepository->fetchSuggestionsById($suggestionId) : [];
        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));

        return $response;
    }

    private function updateSuggestion(ServerRequestInterface $request): ResponseInterface
    {
        $suggestionId = (string)($request->getQueryParams()['suggestionId'] ?? '');
        $reqArguments = $request->getParsedBody();
        if (!is_array($reqArguments)) {
            $reqArguments = [];
        }
        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        if ($suggestionId === '') {
            $response->getBody()->write(json_encode(
                [
                    'status' => 'error',
                    'message' => 'Could not update suggestion - invalid request.',
                ],
                JSON_THROW_ON_ERROR
            ));

            return $response;
        }

        $suggestion = $this->suggestionRepository->getSuggestion($suggestionId);

        if (empty($suggestion)) {
            $response->getBody()->write(json_encode(
                [
                    'status' => 'error',
                    'message' => 'Suggestion not found',
                ],
                JSON_THROW_ON_ERROR
            ));

            return $response;
        }

        $hasComments = isset($reqArguments['has_comments']) && $reqArguments['has_comments'] === 'true';

        $this->suggestionRepository->updateSuggestion($suggestionId, $hasComments);
        $response->getBody()->write(json_encode(
            [
                'status' => 'success',
                'message' => 'Suggestion Updated',
            ],
            JSON_THROW_ON_ERROR
        ));

        return $response;
    }

    private function addSuggestion(ServerRequestInterface $request): ResponseInterface
    {
        $createdAt = time();
        $parsedBody = $request->getParsedBody();
        if (!is_array($parsedBody)) {
            $parsedBody = [];
        }
        $suggestionId = $parsedBody['id'] ?? null;

        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');

        $authorId = $this->currentUser;
        $type = $parsedBody['type'] ?? null;
        $data = $parsedBody['data'] ?? null;

        /**
         * If the `original_suggestion_id` field is set, it means that this suggestion has been
         * created as a result of editing other existing suggestion contents (e.g. the existing
         * suggestion could be split to two separate suggestions).
         * In this case, the current application user may be not the original author of this
         * suggestion, so it is required to fetch the original suggestion and assign the
         * id of the original author.
         */
        if (!empty($parsedBody['original_suggestion_id'])) {
            $originalSuggestion = $this->getSuggestion((string)$parsedBody['original_suggestion_id']);

            if (!empty($originalSuggestion)) {
                $authorId = (int)$originalSuggestion['user_id'];
                $createdAt = (int)$originalSuggestion['created_at'];
                $type = $originalSuggestion['type'];
                $data = $originalSuggestion['data'];
            }
        }

        $suggestionData = [
            'id' => $suggestionId,
            'type' => $type,
            'user_id' => $authorId,
            'created_at' => $createdAt,
            'data' => $data,
        ];

        $this->suggestionRepository->saveSuggestion($suggestionData);
        $response->getBody()->write(json_encode(
            [
                'id' => $suggestionId,
                'created_at' => $createdAt,
            ],
            JSON_THROW_ON_ERROR
        ));

        return $response;
    }

    private function getSuggestion(string $suggestionId): ?array
    {
        $suggestion = $this->suggestionRepository->checkExisting($suggestionId);
        if (!empty($suggestion['data'])) {
            $suggestion['data'] = json_decode((string)$suggestion['data']);
        }

        return $suggestion;
    }
}
