<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a booking was made: the panel, the hotel's website (public API) or Telegram.
     *
     * It is a new column because `reservations.source` already exists with another meaning (the commercial channel the
     * guest came from: direct, WhatsApp, Booking.com…). The index serves the notifications of bookings that arrive from
     * outside the panel: "of this hotel, from these origins, created after this moment".
     */
    public function up(): void
    {
        foreach (['reservations', 'space_bookings'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('origin', 30)->default('panel');
                $table->index(['hotel_id', 'origin', 'created_at'], $table->getTable().'_origin_feed_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['reservations', 'space_bookings'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex($table->getTable().'_origin_feed_index');
                $table->dropColumn('origin');
            });
        }
    }
};
