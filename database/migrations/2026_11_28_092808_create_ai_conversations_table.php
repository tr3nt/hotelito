<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            $table->string('channel', 20)->default('simulator');
            // Phone number or chat id of the channel, e.g. a WhatsApp number.
            $table->string('external_id')->nullable();
            $table->string('guest_name')->nullable();
            $table->string('guest_phone', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['hotel_id', 'last_message_at']);
            $table->index(['hotel_id', 'channel', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
    }
};
