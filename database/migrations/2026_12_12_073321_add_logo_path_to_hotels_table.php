<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Path of the hotel's logo inside the `public` disk, e.g. `hotels/3/logo_1765000000.png`.
     */
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->string('logo_path', 255)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });
    }
};
