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
        Schema::create('space_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hotels')->restrictOnDelete();
            $table->foreignId('space_id')->constrained('spaces')->restrictOnDelete();
            // Set when the client is already a guest of the hotel.
            $table->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            $table->string('client_name', 150);
            $table->string('client_phone', 30)->nullable();
            $table->string('client_email')->nullable();
            $table->string('event_name', 150);
            // A calendar date and a time range in the hotel's time zone.
            $table->date('event_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('guests_count')->nullable();
            $table->decimal('total_amount', 10, 2);
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            // Who recorded the event.
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['hotel_id', 'event_date']);
            $table->index(['space_id', 'event_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('space_bookings');
    }
};
