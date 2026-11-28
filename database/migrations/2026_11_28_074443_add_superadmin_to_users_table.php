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
            // Platform staff who administer the client hotels. They have no hotel and no hotel role.
            $table->boolean('is_superadmin')->default(false)->after('is_active');
            // A superadmin has no role inside a hotel, so the role can be empty.
            $table->string('role', 20)->nullable()->default('receptionist')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_superadmin');
            $table->string('role', 20)->nullable(false)->default('receptionist')->change();
        });
    }
};
