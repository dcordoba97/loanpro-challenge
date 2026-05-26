<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            // Per-category newest-first listing.
            $table->index(['category_id', 'created_at'], 'messages_category_created_idx');
            // Global newest-first listing.
            $table->index('created_at', 'messages_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
