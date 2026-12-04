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
        Schema::create('space_booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hotels')->restrictOnDelete();
            $table->foreignId('space_booking_id')->constrained('space_bookings')->cascadeOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 10, 2);
            // A moment, stored in the application's time zone like the payments of reservations.
            $table->dateTime('paid_at');
            $table->text('notes')->nullable();
            // Who received the money.
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['hotel_id', 'paid_at']);
            $table->index('space_booking_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('space_booking_payments');
    }
};
