<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\InvalidCfdiException;
use App\Services\Cfdi\AmountInWords;
use App\Services\Cfdi\SatCatalogs;
use DOMDocument;
use DOMElement;

/**
 * Reads a stamped CFDI 3.3 or 4.0 (the XML the SAT gives back) and returns what the printed version shows.
 *
 * The XML comes from a person, so it is treated as hostile: documents with a DOCTYPE or entities are refused
 * (a CFDI never has them), nothing external is loaded, and the file is read in memory and never stored.
 * Every problem is an `InvalidCfdiException` with a message ready to show in es-MX.
 *
 * @phpstan-type Tax array{impuesto: string|null, impuesto_nombre: string, tipo_factor: string|null, tasa_o_cuota: string|null, tasa_porcentaje: string|null, base: string|null, importe: string|null}
 */
class CfdiXmlParserService
{
    private const NS_CFDI_40 = 'http://www.sat.gob.mx/cfd/4';

    private const NS_CFDI_33 = 'http://www.sat.gob.mx/cfd/3';

    private const NS_TFD = 'http://www.sat.gob.mx/TimbreFiscalDigital';

    private const NS_LOCAL_TAXES = 'http://www.sat.gob.mx/implocal';

    /** Largest total the printed version supports (below one trillion), far above any real invoice. */
    private const MAX_TOTAL = 1.0E12;

    private const SAT_VERIFICATION_URL = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx';

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidCfdiException
     */
    public function parse(string $xml): array
    {
        $root = $this->load($xml);

        $version = (string) $root->getAttribute('Version');

        if (! in_array($version, ['3.3', '4.0'], true)) {
            throw new InvalidCfdiException(__('cfdi.unsupported_version'));
        }

        $emitter = $this->requiredChild($root, 'Emisor');
        $receiver = $this->requiredChild($root, 'Receptor');
        $concepts = $this->requiredChild($root, 'Conceptos');
        $stamp = $this->stamp($root);

        $total = $root->getAttribute('Total');

        // A real total is a plain, finite, non-negative amount. Anything else (text, "1e9999", billions of trillions)
        // would overflow the amount in words and the JSON, so it is refused as a bad file instead of failing later.
        if (! is_numeric($total) || ! is_finite((float) $total) || (float) $total < 0 || (float) $total >= self::MAX_TOTAL) {
            throw new InvalidCfdiException(__('cfdi.missing_total'));
        }

        $currency = $this->attribute($root, 'Moneda') ?? 'MXN';
        $seal = $this->attribute($root, 'Sello');

        $data = [
            'version' => $version,
            'serie' => $this->attribute($root, 'Serie'),
            'folio' => $this->attribute($root, 'Folio'),
            'fecha' => $this->attribute($root, 'Fecha'),
            'forma_pago' => $this->attribute($root, 'FormaPago'),
            'forma_pago_label' => SatCatalogs::paymentForm($this->attribute($root, 'FormaPago')),
            'metodo_pago' => $this->attribute($root, 'MetodoPago'),
            'metodo_pago_label' => SatCatalogs::paymentMethod($this->attribute($root, 'MetodoPago')),
            'moneda' => $currency,
            'tipo_cambio' => $this->attribute($root, 'TipoCambio'),
            'tipo_de_comprobante' => $this->attribute($root, 'TipoDeComprobante'),
            'tipo_de_comprobante_label' => SatCatalogs::voucherType($this->attribute($root, 'TipoDeComprobante')),
            'lugar_expedicion' => $this->attribute($root, 'LugarExpedicion'),
            'exportacion' => $this->attribute($root, 'Exportacion'),
            'exportacion_label' => SatCatalogs::export($this->attribute($root, 'Exportacion')),
            'sub_total' => $this->attribute($root, 'SubTotal') ?? '0',
            'descuento' => $this->attribute($root, 'Descuento'),
            'total' => $total,
            'no_certificado' => $this->attribute($root, 'NoCertificado'),
            'sello' => $seal,
            'emisor' => [
                'rfc' => $this->attribute($emitter, 'Rfc'),
                'nombre' => $this->attribute($emitter, 'Nombre'),
                'regimen_fiscal' => $this->attribute($emitter, 'RegimenFiscal'),
                'regimen_fiscal_label' => SatCatalogs::taxRegime($this->attribute($emitter, 'RegimenFiscal')),
            ],
            'receptor' => [
                'rfc' => $this->attribute($receiver, 'Rfc'),
                'nombre' => $this->attribute($receiver, 'Nombre'),
                'domicilio_fiscal' => $this->attribute($receiver, 'DomicilioFiscalReceptor'),
                'regimen_fiscal' => $this->attribute($receiver, 'RegimenFiscalReceptor'),
                'regimen_fiscal_label' => SatCatalogs::taxRegime($this->attribute($receiver, 'RegimenFiscalReceptor')),
                'uso_cfdi' => $this->attribute($receiver, 'UsoCFDI'),
                'uso_cfdi_label' => SatCatalogs::cfdiUse($this->attribute($receiver, 'UsoCFDI')),
            ],
            'conceptos' => $this->concepts($concepts),
            'impuestos' => $this->taxes($root),
            'timbre' => $stamp,
        ];

        if ($data['emisor']['rfc'] === null || $data['receptor']['rfc'] === null) {
            throw new InvalidCfdiException(__('cfdi.missing_rfc'));
        }

        $data['total_en_letra'] = AmountInWords::format($total, $currency);
        $data['qr_url'] = $this->verificationUrl($data);
        $data['cadena_original'] = $this->originalString($stamp);

        return $data;
    }

    /**
     * Loads the XML without ever resolving entities or touching the network, and returns the root `Comprobante`.
     */
    private function load(string $xml): DOMElement
    {
        $xml = trim($xml);

        if ($xml === '') {
            throw new InvalidCfdiException(__('cfdi.empty_file'));
        }

        // A CFDI never declares a DTD or entities. Refusing them closes XXE and "billion laughs" attacks before parsing.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml) === 1) {
            throw new InvalidCfdiException(__('cfdi.forbidden_declaration'));
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument;
            $document->resolveExternals = false;
            $document->substituteEntities = false;

            // No LIBXML_NOENT and no DTD flags: entities are never expanded. LIBXML_NONET blocks network access.
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded || $document->documentElement === null) {
            throw new InvalidCfdiException(__('cfdi.corrupt_xml'));
        }

        if ($document->doctype !== null) {
            throw new InvalidCfdiException(__('cfdi.forbidden_declaration'));
        }

        $root = $document->documentElement;

        if ($root->localName !== 'Comprobante' || ! in_array($root->namespaceURI, [self::NS_CFDI_40, self::NS_CFDI_33], true)) {
            throw new InvalidCfdiException(__('cfdi.not_a_cfdi'));
        }

        return $root;
    }

    /**
     * @return array<string, string|null>
     */
    private function stamp(DOMElement $root): array
    {
        $complement = $this->child($root, 'Complemento');
        $stamp = $complement === null ? null : $this->child($complement, 'TimbreFiscalDigital', self::NS_TFD);

        if ($stamp === null || $this->attribute($stamp, 'UUID') === null) {
            throw new InvalidCfdiException(__('cfdi.not_stamped'));
        }

        return [
            'version' => $this->attribute($stamp, 'Version') ?? '1.1',
            'uuid' => $this->attribute($stamp, 'UUID'),
            'fecha_timbrado' => $this->attribute($stamp, 'FechaTimbrado'),
            'rfc_prov_certif' => $this->attribute($stamp, 'RfcProvCertif'),
            'leyenda' => $this->attribute($stamp, 'Leyenda'),
            'sello_cfd' => $this->attribute($stamp, 'SelloCFD'),
            'no_certificado_sat' => $this->attribute($stamp, 'NoCertificadoSAT'),
            'sello_sat' => $this->attribute($stamp, 'SelloSAT'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function concepts(DOMElement $concepts): array
    {
        $list = [];

        foreach ($this->children($concepts, 'Concepto') as $concept) {
            $taxes = $this->child($concept, 'Impuestos');

            $list[] = [
                'clave_prod_serv' => $this->attribute($concept, 'ClaveProdServ'),
                'no_identificacion' => $this->attribute($concept, 'NoIdentificacion'),
                'cantidad' => $this->attribute($concept, 'Cantidad'),
                'clave_unidad' => $this->attribute($concept, 'ClaveUnidad'),
                'unidad' => $this->attribute($concept, 'Unidad'),
                'descripcion' => $this->attribute($concept, 'Descripcion'),
                'valor_unitario' => $this->attribute($concept, 'ValorUnitario'),
                'importe' => $this->attribute($concept, 'Importe'),
                'descuento' => $this->attribute($concept, 'Descuento'),
                'objeto_imp' => $this->attribute($concept, 'ObjetoImp'),
                'traslados' => $taxes === null ? [] : $this->taxLines($taxes, 'Traslados', 'Traslado'),
                'retenciones' => $taxes === null ? [] : $this->taxLines($taxes, 'Retenciones', 'Retencion'),
            ];
        }

        if ($list === []) {
            throw new InvalidCfdiException(__('cfdi.no_concepts'));
        }

        return $list;
    }

    /**
     * Totals and breakdown of the taxes of the whole voucher, with the local taxes (such as the lodging tax).
     *
     * @return array<string, mixed>
     */
    private function taxes(DOMElement $root): array
    {
        $taxes = $this->child($root, 'Impuestos');

        return [
            'total_trasladados' => $taxes === null ? null : $this->attribute($taxes, 'TotalImpuestosTrasladados'),
            'total_retenidos' => $taxes === null ? null : $this->attribute($taxes, 'TotalImpuestosRetenidos'),
            'traslados' => $taxes === null ? [] : $this->taxLines($taxes, 'Traslados', 'Traslado'),
            'retenciones' => $taxes === null ? [] : $this->taxLines($taxes, 'Retenciones', 'Retencion'),
            'locales' => $this->localTaxes($root),
        ];
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function taxLines(DOMElement $parent, string $group, string $line): array
    {
        $container = $this->child($parent, $group);
        $lines = [];

        foreach ($container === null ? [] : $this->children($container, $line) as $tax) {
            $rate = $this->attribute($tax, 'TasaOCuota');

            $lines[] = [
                'impuesto' => $this->attribute($tax, 'Impuesto'),
                'impuesto_nombre' => SatCatalogs::taxName($this->attribute($tax, 'Impuesto')),
                'tipo_factor' => $this->attribute($tax, 'TipoFactor'),
                'tasa_o_cuota' => $rate,
                'tasa_porcentaje' => is_numeric($rate) ? rtrim(rtrim(number_format((float) $rate * 100, 4, '.', ''), '0'), '.') : null,
                'base' => $this->attribute($tax, 'Base'),
                'importe' => $this->attribute($tax, 'Importe'),
            ];
        }

        return $lines;
    }

    /**
     * @return array{total_traslados: string|null, total_retenciones: string|null, traslados: list<array<string, string|null>>, retenciones: list<array<string, string|null>>}
     */
    private function localTaxes(DOMElement $root): array
    {
        $complement = $this->child($root, 'Complemento');
        $local = $complement === null ? null : $this->child($complement, 'ImpuestosLocales', self::NS_LOCAL_TAXES);

        $result = ['total_traslados' => null, 'total_retenciones' => null, 'traslados' => [], 'retenciones' => []];

        if ($local === null) {
            return $result;
        }

        $result['total_traslados'] = $this->attribute($local, 'TotaldeTraslados');
        $result['total_retenciones'] = $this->attribute($local, 'TotaldeRetenciones');

        foreach ($this->children($local, 'TrasladosLocales', self::NS_LOCAL_TAXES) as $tax) {
            $result['traslados'][] = [
                'nombre' => $this->attribute($tax, 'ImpLocTrasladado'),
                'tasa' => $this->attribute($tax, 'TasadeTraslado'),
                'importe' => $this->attribute($tax, 'Importe'),
            ];
        }

        foreach ($this->children($local, 'RetencionesLocales', self::NS_LOCAL_TAXES) as $tax) {
            $result['retenciones'][] = [
                'nombre' => $this->attribute($tax, 'ImpLocRetenido'),
                'tasa' => $this->attribute($tax, 'TasadeRetencion'),
                'importe' => $this->attribute($tax, 'Importe'),
            ];
        }

        return $result;
    }

    /**
     * The address the QR code of the printed CFDI opens in the SAT's verification page. The total has 10 digits
     * before the point and 6 after it, and `fe` is the last 8 characters of the CFD seal, as the SAT defines it.
     *
     * @param  array<string, mixed>  $data
     */
    private function verificationUrl(array $data): string
    {
        $seal = (string) ($data['timbre']['sello_cfd'] ?? $data['sello'] ?? '');

        return self::SAT_VERIFICATION_URL.'?'.implode('&', [
            'id='.$this->queryValue((string) $data['timbre']['uuid']),
            're='.$this->queryValue((string) $data['emisor']['rfc']),
            'rr='.$this->queryValue((string) $data['receptor']['rfc']),
            'tt='.str_pad(number_format((float) $data['total'], 6, '.', ''), 17, '0', STR_PAD_LEFT),
            'fe='.$this->queryValue(substr($seal, -8)),
        ]);
    }

    /**
     * Escapes only what would break the query string. The `=` that ends a base64 seal stays as it is, the way the
     * SAT prints it; `+` must be escaped or it would be read as a space.
     */
    private function queryValue(string $value): string
    {
        return strtr($value, ['%' => '%25', '&' => '%26', '#' => '%23', '+' => '%2B', ' ' => '%20']);
    }

    /**
     * Original string of the SAT's digital certification complement: `||1.1|UUID|FechaTimbrado|RfcProvCertif|SelloCFD|NoCertificadoSAT||`
     * (with the "Leyenda" after the provider's RFC only when the stamp has one).
     *
     * @param  array<string, string|null>  $stamp
     */
    private function originalString(array $stamp): string
    {
        $fields = [
            $stamp['version'],
            $stamp['uuid'],
            $stamp['fecha_timbrado'],
            $stamp['rfc_prov_certif'],
            ...($stamp['leyenda'] === null ? [] : [$stamp['leyenda']]),
            $stamp['sello_cfd'],
            $stamp['no_certificado_sat'],
        ];

        return '||'.implode('|', array_map(fn (?string $value): string => (string) $value, $fields)).'||';
    }

    private function requiredChild(DOMElement $parent, string $name): DOMElement
    {
        return $this->child($parent, $name) ?? throw new InvalidCfdiException(__('cfdi.missing_node', ['node' => $name]));
    }

    private function child(DOMElement $parent, string $name, ?string $namespace = null): ?DOMElement
    {
        return $this->children($parent, $name, $namespace)[0] ?? null;
    }

    /**
     * Direct children by local name, so the prefix the issuer chose (`cfdi:`, `c:`…) does not matter.
     *
     * @return list<DOMElement>
     */
    private function children(DOMElement $parent, string $name, ?string $namespace = null): array
    {
        $found = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $name && ($namespace === null || $node->namespaceURI === $namespace)) {
                $found[] = $node;
            }
        }

        return $found;
    }

    private function attribute(DOMElement $element, string $name): ?string
    {
        if (! $element->hasAttribute($name)) {
            return null;
        }

        $value = trim($element->getAttribute($name));

        return $value === '' ? null : $value;
    }
}
