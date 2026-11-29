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
        Schema::table('hotels', function (Blueprint $table) {
            $table->boolean('whatsapp_enabled')->default(false)->after('whatsapp');
            // Meta's id of the hotel's WhatsApp number. Every webhook carries it, so it must belong to one hotel only.
            $table->string('whatsapp_phone_number_id')->nullable()->unique()->after('whatsapp_enabled');
            // Stored encrypted (cast on the model); it can be long.
            $table->text('whatsapp_access_token')->nullable()->after('whatsapp_phone_number_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropUnique(['whatsapp_phone_number_id']);
            $table->dropColumn(['whatsapp_enabled', 'whatsapp_phone_number_id', 'whatsapp_access_token']);
        });
    }
};
