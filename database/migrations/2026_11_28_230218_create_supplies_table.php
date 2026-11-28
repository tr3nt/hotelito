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
        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            $table->string('name');
            // Cast to App\Enums\SupplyCategory and App\Enums\SupplyStatus.
            $table->string('category', 20);
            $table->string('status', 20)->default('sufficient');
            // Sale price in MXN, only for minibar products charged to the room.
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->string('notes')->nullable();
            // Who last changed the traffic light, and when.
            $table->foreignId('status_updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('status_updated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplies');
    }
};
