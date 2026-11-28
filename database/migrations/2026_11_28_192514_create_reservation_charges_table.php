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
        Schema::create('reservation_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained('hotels')->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            // Who recorded the charge.
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 20);
            $table->string('description', 150);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            // Always quantity x unit price, calculated by the server.
            $table->decimal('total_amount', 10, 2);
            $table->timestamp('charged_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservation_charges');
    }
};
