<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The summary of a parsed CFDI shown before the PDF is made: who issues and receives it, its folio and its total.
 * Seals and certificates stay out; the person only needs to confirm it is the right invoice.
 *
 * @property array<string, mixed> $resource The result of `CfdiXmlParserService::parse()`.
 */
class CfdiPreviewResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cfdi = $this->resource;

        return [
            'version' => $cfdi['version'],
            'uuid' => $cfdi['timbre']['uuid'],
            'serie' => $cfdi['serie'],
            'folio' => $cfdi['folio'],
            'fecha' => $cfdi['fecha'],
            'tipo_de_comprobante_label' => $cfdi['tipo_de_comprobante_label'],
            'moneda' => $cfdi['moneda'],
            'total' => (float) $cfdi['total'],
            'total_en_letra' => $cfdi['total_en_letra'],
            'emisor' => ['rfc' => $cfdi['emisor']['rfc'], 'nombre' => $cfdi['emisor']['nombre']],
            'receptor' => ['rfc' => $cfdi['receptor']['rfc'], 'nombre' => $cfdi['receptor']['nombre']],
            'conceptos' => array_map(fn (array $concept): array => [
                'descripcion' => $concept['descripcion'],
                'cantidad' => $concept['cantidad'],
                'importe' => (float) $concept['importe'],
            ], $cfdi['conceptos']),
        ];
    }
}
