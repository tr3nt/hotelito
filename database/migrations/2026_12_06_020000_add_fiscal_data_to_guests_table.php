<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     * (Reserved for future use - no changes to guests table needed for invoice control)
     */
    public function up(): void
    {
        // No-op: Invoice control does not require guest fiscal data
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op
    }
};
