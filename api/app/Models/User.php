<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Plain Eloquent model — no auth, no notifications. The challenge brief omits
 * passwords and the candidate-authored channel layer replaces Laravel's
 * Notification facility, so we don't extend Authenticatable or use Notifiable.
 */
final class User extends Model
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
    ];
}
