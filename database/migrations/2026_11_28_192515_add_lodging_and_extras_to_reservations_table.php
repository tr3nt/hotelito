<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `total_amount` becomes lodging plus extras. Until now it was only the lodging, so existing
     * reservations start with all of it as lodging and no extras.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->decimal('lodging_amount', 10, 2)->default(0)->after('nightly_rate');
            $table->decimal('extras_amount', 10, 2)->default(0)->after('lodging_amount');
        });

        DB::table('reservations')->update(['lodging_amount' => DB::raw('total_amount')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['lodging_amount', 'extras_amount']);
        });
    }
};
