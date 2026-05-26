<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')
                ->constrained('messages')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('channel_id')
                ->constrained('channels')
                ->restrictOnDelete();
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestamps();

            $table->index('message_id', 'notification_logs_message_idx');
            $table->index(['user_id', 'created_at'], 'notification_logs_user_created_idx');
            $table->index('status', 'notification_logs_status_idx');
            $table->index('created_at', 'notification_logs_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
