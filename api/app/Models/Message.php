<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Persisted message addressed to a category. The repository layer is the
 * only consumer of this model — controllers and services never see it.
 */
final class Message extends Model
{
    protected $fillable = [
        'category_id',
        'body',
    ];
}
