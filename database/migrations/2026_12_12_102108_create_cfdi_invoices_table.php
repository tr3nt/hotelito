<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stamped CFDI of a hotel: the ones it issued (income) and the ones it received from suppliers (expense).
     *
     * `xml_content` keeps the original XML text untouched, because that exact text is what the SAT validates. The other
     * columns are only what the lists need, copied from it when the file is uploaded.
     */
    public function up(): void
    {
        Schema::create('cfdi_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('uuid', 60)->nullable();
            $table->string('serie', 30)->nullable();
            $table->string('folio', 40)->nullable();
            $table->string('emisor_rfc', 20)->nullable();
            $table->string('emisor_name', 180)->nullable();
            $table->string('receptor_rfc', 20)->nullable();
            $table->string('receptor_name', 180)->nullable();
            $table->decimal('subtotal', 12, 2)->nullable();
            $table->decimal('total', 12, 2)->nullable();
            $table->string('currency', 10)->default('MXN');
            $table->timestamp('issued_at')->nullable();
            $table->string('notes', 300)->nullable();
            $table->mediumText('xml_content');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // The same invoice cannot be loaded twice in a hotel; another hotel may have it (a client and its supplier).
            $table->unique(['hotel_id', 'uuid']);
            $table->index(['hotel_id', 'type', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cfdi_invoices');
    }
};
