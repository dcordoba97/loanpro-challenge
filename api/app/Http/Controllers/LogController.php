<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Http\Resources\NotificationLogResource;
use Illuminate\Http\Request;

/**
 * Newest-first log listing with optional cursor. Cursor format is opaque to
 * the client — produced and consumed by the repository.
 */
final class LogController
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT     = 200;

    public function __construct(
        private readonly NotificationLogRepositoryInterface $logs,
    ) {}

    public function index(Request $request): array
    {
        $limit = max(1, min(
            (int) $request->query('limit', (string) self::DEFAULT_LIMIT),
            self::MAX_LIMIT,
        ));

        $cursor = $request->query('cursor');
        $cursor = is_string($cursor) && $cursor !== '' ? $cursor : null;

        $page = $this->logs->paginateNewestFirst($limit, $cursor);

        return [
            'data'        => NotificationLogResource::collection($page->data)->resolve($request),
            'next_cursor' => $page->nextCursor,
        ];
    }
}
