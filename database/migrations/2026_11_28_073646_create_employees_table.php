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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            // Most employees have no login; only those who use the system are linked to a user.
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('full_name');
            $table->string('position', 100);
            $table->string('phone', 30)->nullable();
            // Cast to App\Enums\PayFrequency.
            $table->string('pay_frequency', 20)->default('weekly');
            // Agreed pay in MXN for each pay period.
            $table->decimal('base_pay', 10, 2)->default(0);
            $table->date('hired_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
