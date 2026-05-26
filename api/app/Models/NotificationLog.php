<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One delivery attempt per (message, user, channel). Owned exclusively by
 * EloquentNotificationLogRepository — no other layer touches this model.
 */
final class NotificationLog extends Model
{
    protected $fillable = [
        'message_id',
        'user_id',
        'channel_id',
        'status',
        'attempts',
        'error',
        'payload',
        'sent_at',
    ];

    protected $casts = [
        'attempts' => 'int',
        'sent_at'  => 'immutable_datetime',
    ];
}
