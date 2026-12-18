<?php

/**
 * This file is part of the package T3Planet/rte-ckeditor-pack.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Controller;

use Psr\Http\Message\ServerRequestInterface;
use T3Planet\RteCkeditorPack\Domain\Repository\CommentsRepository;
use T3Planet\RteCkeditorPack\Utility\WorkspaceScopeUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\JsonResponse;

class CommentsController
{
    protected CommentsRepository $commentRepository;

    public function __construct(
        CommentsRepository $commentRepository,
        private readonly Context $context,
    ) {
        $this->commentRepository = $commentRepository;
    }

    public function saveCommentsAction(ServerRequestInterface $request): JsonResponse
    {
        $userId = (int)$this->context->getPropertyFromAspect('backend.user', 'id');
        if ($userId <= 0) {
            return new JsonResponse(['status' => 'ERROR', 'message' => 'Backend authentication required'], 401);
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return new JsonResponse(['status' => 'ERROR', 'message' => 'Invalid request body'], 400);
        }

        $rteID = WorkspaceScopeUtility::scopeRteId((string)($body['rteId'] ?? ''));
        $workspaceId = WorkspaceScopeUtility::currentWorkspaceId();
        $rawComments = $body['commentsData'] ?? '[]';
        $threadData = is_string($rawComments) ? json_decode($rawComments, true) : $rawComments;
        if (!is_array($threadData)) {
            return new JsonResponse(['status' => 'ERROR', 'message' => 'Invalid comments payload'], 400);
        }

        foreach ($threadData as $thread) {
            if (!is_array($thread) || empty($thread['threadId']) || empty($thread['comments']) || !is_array($thread['comments'])) {
                continue;
            }

            $isResolved = isset($thread['resolvedAt']) || isset($thread['resolvedBy']);
            $resolvedAt = null;
            $resolvedBy = null;

            if ($isResolved) {
                $resolvedAt = $this->normalizeTimestamp($thread['resolvedAt'] ?? null) ?? time();
                // Always attribute resolve to the authenticated backend user.
                $resolvedBy = $userId;
            }

            $threadId = (string)$thread['threadId'];
            if ($workspaceId > 0) {
                $this->commentRepository->ensureDraftThread($threadId, $workspaceId, $rteID);
            }

            foreach ($thread['comments'] as $comment) {
                if (!is_array($comment) || empty($comment['commentId'])) {
                    continue;
                }

                if ($this->commentRepository->checkExisting($comment['commentId'], $workspaceId)) {
                    if ($isResolved) {
                        $this->commentRepository->markThreadAsResolved(
                            $threadId,
                            $resolvedAt,
                            $resolvedBy,
                            $workspaceId
                        );
                    } else {
                        $this->commentRepository->markThreadAsUnresolved(
                            $threadId,
                            $workspaceId
                        );
                    }
                    continue;
                }

                $contentId = 0;
                if (preg_match('/data\[[^\]]+\]\[(\d+)\]\[[^\]]+\]/', $rteID, $matches)) {
                    $contentId = (int)$matches[1];
                }

                $data = [
                    'content_id' => $contentId,
                    'rte_id' => $rteID,
                    'user_id' => $userId,
                    'thread_id' => $threadId,
                    'id' => (string)$comment['commentId'],
                    'content' => (string)($comment['content'] ?? ''),
                    'created_at' => $this->normalizeTimestamp($comment['createdAt'] ?? null) ?? time(),
                    'resolved_at' => $resolvedAt,
                    'resolved_by' => $resolvedBy,
                    'workspace_id' => $workspaceId,
                ];
                $this->commentRepository->saveComment($data);
            }
        }

        return new JsonResponse(['status' => 'OK']);
    }

    /**
     * @throws \JsonException
     */
    public function fetchCommentsAction(ServerRequestInterface $request): JsonResponse
    {
        $userId = (int)$this->context->getPropertyFromAspect('backend.user', 'id');
        if ($userId <= 0) {
            return new JsonResponse(['status' => 'ERROR', 'message' => 'Backend authentication required'], 401);
        }

        $threadId = (string)($request->getQueryParams()['threadId'] ?? '');
        if ($threadId === '') {
            return new JsonResponse([]);
        }

        $workspaceId = WorkspaceScopeUtility::currentWorkspaceId();
        $comments = $this->commentRepository->fetchCommentsByThreatId($threadId, $workspaceId) ?: [];

        $rteId = WorkspaceScopeUtility::scopeRteId((string)($request->getQueryParams()['rteId'] ?? ''), $workspaceId);
        if ($rteId !== '' && $comments !== []) {
            $allowed = false;
            foreach ($comments as $row) {
                $rowRteId = (string)($row['rte_id'] ?? '');
                if (
                    $rowRteId === $rteId
                    || WorkspaceScopeUtility::unscopeRteId($rowRteId) === WorkspaceScopeUtility::unscopeRteId($rteId)
                ) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                return new JsonResponse(['status' => 'ERROR', 'message' => 'Comment thread not found for this field'], 404);
            }
        }

        return new JsonResponse($comments);
    }

    private function normalizeTimestamp(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $asInt = (int)$value;
            // CKEditor sometimes sends ms
            return $asInt > 9999999999 ? (int)floor($asInt / 1000) : $asInt;
        }
        if (is_string($value)) {
            $parsed = strtotime($value);
            return $parsed !== false ? $parsed : null;
        }

        return null;
    }
}
