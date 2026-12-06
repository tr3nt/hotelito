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
        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'requires_invoice')) {
                $table->boolean('requires_invoice')->default(false)->after('notes');
            }
            if (! Schema::hasColumn('reservations', 'invoice_status')) {
                $table->string('invoice_status', 20)->default('not_required')->after('requires_invoice');
                $table->index('invoice_status');
            }
            if (! Schema::hasColumn('reservations', 'invoice_folio')) {
                $table->string('invoice_folio', 60)->nullable()->after('invoice_status');
            }
            if (! Schema::hasColumn('reservations', 'invoiced_at')) {
                $table->timestamp('invoiced_at')->nullable()->after('invoice_folio');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['requires_invoice', 'invoice_status', 'invoice_folio', 'invoiced_at']);
        });
    }
};
