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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            $table->foreignId('reservation_id')->index()->constrained('reservations')->restrictOnDelete();
            // The user who recorded the movement.
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Cast to App\Enums\PaymentType and App\Enums\PaymentMethod.
            $table->string('type', 20)->default('payment');
            $table->string('method', 20);
            // Always positive, in MXN. The type says whether it adds or subtracts.
            $table->decimal('amount', 10, 2);
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            // Serves the cash-register cut by date.
            $table->index(['hotel_id', 'paid_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
