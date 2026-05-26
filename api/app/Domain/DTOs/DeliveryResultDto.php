<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

use App\Domain\Enums\DeliveryStatus;

/**
 * Channel-sender output. The `success`/`failure` named constructors keep
 * sender call sites readable and constrain the status ↔ field pairing
 * (no failure with a payload, no success with an error).
 */
final readonly class DeliveryResultDto
{
    public function __construct(
        public DeliveryStatus $status,
        public ?array $payload = null,
        public ?string $error = null,
    ) {}

    public static function success(?array $payload = null): self
    {
        return new self(DeliveryStatus::Sent, $payload, null);
    }

    public static function failure(string $error): self
    {
        return new self(DeliveryStatus::Failed, null, $error);
    }
}
