<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\DTOs\DispatchResultDto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes a DispatchResultDto (message + queued attempts) into the JSON
 * shape returned by POST /api/messages.
 *
 * @property-read DispatchResultDto $resource
 */
final class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $message = $this->resource->message;

        return [
            'id'              => $message->id,
            'category_id'     => $message->categoryId,
            'body'            => $message->body,
            'created_at'      => $message->createdAt->format(DATE_ATOM),
            'queued_attempts' => $this->resource->queuedAttempts,
        ];
    }
}
