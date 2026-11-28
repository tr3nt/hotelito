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
        Schema::create('staff_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            $table->foreignId('employee_id')->index()->constrained('employees')->restrictOnDelete();
            // The user who recorded the payment.
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Cast to App\Enums\StaffPaymentType and App\Enums\PaymentMethod.
            $table->string('type', 20)->default('salary');
            $table->string('method', 20);
            // Always positive, in MXN.
            $table->decimal('amount', 10, 2);
            // Calendar date in the hotel's time zone.
            $table->date('paid_at');
            // E.g. "Semana 48" or "1ra quincena nov".
            $table->string('period_label', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['hotel_id', 'paid_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_payments');
    }
};
