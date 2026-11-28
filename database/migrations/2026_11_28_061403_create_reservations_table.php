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
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            // Consecutive per hotel, e.g. RES-0001.
            $table->string('code', 20);
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->restrictOnDelete();
            // The stay is the half-open range [check_in_date, check_out_date).
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedSmallInteger('nights');
            $table->unsignedTinyInteger('adults')->default(2);
            $table->unsignedTinyInteger('children')->default(0);
            // Amounts in MXN.
            $table->decimal('nightly_rate', 10, 2);
            $table->decimal('total_amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            // Cast to App\Enums\ReservationStatus and App\Enums\ReservationSource.
            $table->string('status', 20)->default('confirmed');
            $table->string('source', 20)->default('direct');
            $table->text('notes')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamps();

            $table->unique(['hotel_id', 'code']);
            // Serves the overlap query that prevents overbooking.
            $table->index(['hotel_id', 'room_id', 'check_in_date', 'check_out_date'], 'reservations_availability_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
