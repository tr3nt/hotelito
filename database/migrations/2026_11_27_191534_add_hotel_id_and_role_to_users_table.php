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
        Schema::table('users', function (Blueprint $table) {
            // Nullable only for future platform superadmins. Hotel users always have a hotel.
            $table->foreignId('hotel_id')
                ->nullable()
                ->after('id')
                ->index()
                ->constrained('hotels')
                ->restrictOnDelete();

            // Least-privilege default; the value is cast to App\Enums\UserRole.
            $table->string('role', 20)->default('receptionist')->after('password');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hotel_id');
            $table->dropColumn('role');
        });
    }
};
