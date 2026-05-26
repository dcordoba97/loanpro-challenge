<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\DTOs\DeliveryResultDto;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\Enums\ChannelType;

/**
 * Leaf-level contract: one concrete implementation per delivery channel.
 *
 * Implementations are tagged in the container and resolved by ChannelSenderFactory
 * via {@see self::type()} — callers never branch on channel type.
 */
interface ChannelSenderInterface
{
    /**
     * The channel this sender services. Used by the factory to build the type → instance map.
     */
    public function type(): ChannelType;

    /**
     * Perform a single delivery attempt.
     *
     * Implementations must NOT throw for expected delivery failure: they return
     * a DeliveryResultDto with status=Failed and an error string. Throwing is
     * reserved for unexpected exceptions, which the Job layer catches and retries.
     */
    public function send(NotificationAttemptDto $attempt): DeliveryResultDto;
}
