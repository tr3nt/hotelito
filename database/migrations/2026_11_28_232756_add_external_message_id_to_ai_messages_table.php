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
        Schema::table('ai_messages', function (Blueprint $table) {
            // The channel's own id of the message (a WhatsApp "wamid"): incoming ones make webhook retries
            // idempotent, outgoing ones mark that the reply was really sent.
            $table->string('external_message_id')->nullable()->after('tool_name');
            $table->index(['hotel_id', 'external_message_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropIndex(['hotel_id', 'external_message_id']);
            $table->dropColumn('external_message_id');
        });
    }
};
