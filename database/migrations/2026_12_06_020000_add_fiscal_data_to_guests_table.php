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
        Schema::table('guests', function (Blueprint $table): void {
            if (! Schema::hasColumn('guests', 'rfc')) {
                $table->string('rfc', 20)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('guests', 'business_name')) {
                $table->string('business_name', 180)->nullable()->after('rfc');
            }
            if (! Schema::hasColumn('guests', 'fiscal_zip_code')) {
                $table->string('fiscal_zip_code', 10)->nullable()->after('business_name');
            }
            if (! Schema::hasColumn('guests', 'tax_regime')) {
                $table->string('tax_regime', 100)->nullable()->after('fiscal_zip_code');
            }
            if (! Schema::hasColumn('guests', 'cfdi_use')) {
                $table->string('cfdi_use', 100)->nullable()->after('tax_regime');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table): void {
            $table->dropColumn(['rfc', 'business_name', 'fiscal_zip_code', 'tax_regime', 'cfdi_use']);
        });
    }
};
