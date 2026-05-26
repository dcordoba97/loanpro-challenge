<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Services\NotificationDispatchService;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thin entry point. FormRequest validates, service dispatches, Resource
 * serializes. No Eloquent, no domain logic.
 */
final class MessageController
{
    public function __construct(
        private readonly NotificationDispatchService $service,
    ) {}

    public function store(SendMessageRequest $request): JsonResponse
    {
        $result = $this->service->dispatch($request->toDto());

        return MessageResource::make($result)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
