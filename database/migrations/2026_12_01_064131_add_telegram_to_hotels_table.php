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
            $table->boolean('telegram_enabled')->default(false)->after('whatsapp_access_token');
            // Both are stored encrypted (cast on the model); the token can be long.
            $table->text('telegram_bot_token')->nullable()->after('telegram_enabled');
            // Random secret Telegram sends back in the X-Telegram-Bot-Api-Secret-Token header of every update.
            $table->text('telegram_webhook_secret')->nullable()->after('telegram_bot_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn(['telegram_enabled', 'telegram_bot_token', 'telegram_webhook_secret']);
        });
    }
};
