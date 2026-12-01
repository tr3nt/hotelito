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
        Schema::table('users', function (Blueprint $table) {
            // Links the employee with their Telegram account, so the hotel's bot treats them as staff, not as a guest.
            $table->string('telegram_chat_id', 32)->nullable()->after('is_active');
            // The bot always looks a person up inside one hotel.
            $table->index(['hotel_id', 'telegram_chat_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['hotel_id', 'telegram_chat_id']);
            $table->dropColumn('telegram_chat_id');
        });
    }
};
