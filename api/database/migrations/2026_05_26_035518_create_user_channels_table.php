<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('channel_id')
                ->constrained('channels')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'channel_id'], 'user_channels_user_channel_unique');
            // Hot path: "find a user's enabled channels" — user first.
            $table->index('user_id', 'user_channels_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_channels');
    }
};
