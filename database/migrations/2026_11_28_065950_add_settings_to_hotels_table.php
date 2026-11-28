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
        Schema::table('hotels', function (Blueprint $table) {
            // Street, number and neighborhood.
            $table->string('address')->nullable()->after('state');
            // Official contact number of the hotel.
            $table->string('whatsapp', 30)->nullable()->after('phone');
            // Times as HH:MM, shown to guests in confirmations.
            $table->string('check_in_time', 5)->default('15:00')->after('timezone');
            $table->string('check_out_time', 5)->default('12:00')->after('check_in_time');
            // Suggested deposit, 0 to 100.
            $table->unsignedTinyInteger('default_deposit_percent')->nullable()->after('check_out_time');
            $table->text('cancellation_policy')->nullable()->after('default_deposit_percent');
            $table->text('house_rules')->nullable()->after('cancellation_policy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn([
                'address',
                'whatsapp',
                'check_in_time',
                'check_out_time',
                'default_deposit_percent',
                'cancellation_policy',
                'house_rules',
            ]);
        });
    }
};
