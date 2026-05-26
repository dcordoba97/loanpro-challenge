<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * The canonical channel identity used across the domain.
 *
 * Backing values mirror the `channels.code` column so repositories can map
 * enum ↔ DB row by value with no extra lookup table in code.
 */
enum ChannelType: string
{
    case Sms = 'sms';
    case Email = 'email';
    case Push = 'push';
}
