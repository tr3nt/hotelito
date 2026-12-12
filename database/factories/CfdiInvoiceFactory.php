<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CfdiInvoiceType;
use App\Models\CfdiInvoice;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CfdiInvoice>
 */
class CfdiInvoiceFactory extends Factory
{
    /**
     * The XML is a placeholder: use `withXml()` for a real one (the PDF and the XML download read it).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'type' => CfdiInvoiceType::Income,
            'reservation_id' => null,
            'uuid' => Str::upper((string) Str::uuid()),
            'serie' => 'A',
            'folio' => (string) fake()->unique()->numberBetween(1, 99999),
            'emisor_rfc' => 'POS010101AB1',
            'emisor_name' => 'POSADA LOS ARCOS SA DE CV',
            'receptor_rfc' => 'XAXX010101000',
            'receptor_name' => 'PUBLICO EN GENERAL',
            'subtotal' => 1000,
            'total' => 1160,
            'currency' => 'MXN',
            'issued_at' => now(),
            'notes' => null,
            'xml_content' => '<placeholder-xml/>',
            'uploaded_by' => null,
        ];
    }

    public function expense(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CfdiInvoiceType::Expense,
            'emisor_rfc' => 'PRO010101XX1',
            'emisor_name' => 'PROVEEDOR DE INSUMOS SA DE CV',
            'receptor_rfc' => 'POS010101AB1',
            'receptor_name' => 'POSADA LOS ARCOS SA DE CV',
        ]);
    }

    public function withXml(string $xml): static
    {
        return $this->state(fn (array $attributes) => ['xml_content' => $xml]);
    }
}
