<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Lifecycle states a notification_logs row can hold.
 *
 * Backing values mirror the `notification_logs.status` column.
 */
enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
