<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\DTOs\NotificationLogDto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes a flat NotificationLogDto into the nested JSON shape required by
 * GET /api/logs (message + user + channel grouped under their own objects).
 *
 * Payload is intentionally omitted — log history is a verification surface,
 * not a re-emit channel; the simulated body lives only in the DB row.
 *
 * @property-read NotificationLogDto $resource
 */
final class NotificationLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $log = $this->resource;

        return [
            'id'      => $log->id,
            'message' => [
                'id'       => $log->messageId,
                'body'     => $log->messageBody,
                'category' => [
                    'id'   => $log->categoryId,
                    'slug' => $log->categorySlug,
                ],
            ],
            'user' => [
                'id'   => $log->userId,
                'name' => $log->userName,
            ],
            'channel'    => ['code' => $log->channel->value],
            'status'     => $log->status->value,
            'attempts'   => $log->attempts,
            'error'      => $log->error,
            'sent_at'    => $log->sentAt?->format(DATE_ATOM),
            'created_at' => $log->createdAt->format(DATE_ATOM),
        ];
    }
}
