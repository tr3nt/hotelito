<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public API of the hotel: only the SHA-256 hash of the key is stored, never the key itself.
     */
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->string('public_api_key_hash', 64)->nullable()->unique()->after('telegram_enabled');
            $table->string('public_api_key_prefix', 16)->nullable()->after('public_api_key_hash');
            $table->boolean('public_api_enabled')->default(false)->after('public_api_key_prefix');
            $table->json('allowed_web_origins')->nullable()->after('public_api_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->dropUnique(['public_api_key_hash']);
            $table->dropColumn(['public_api_key_hash', 'public_api_key_prefix', 'public_api_enabled', 'allowed_web_origins']);
        });
    }
};
