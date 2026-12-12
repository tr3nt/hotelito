@php
    /** @var array<string, mixed> $cfdi */
    $currency = $cfdi['moneda'];
    $title = match ($cfdi['tipo_de_comprobante']) {
        'I' => __('cfdi.pdf.invoice'),
        'E' => __('cfdi.pdf.credit_note'),
        default => __('cfdi.pdf.voucher'),
    };
    $serieFolio = trim(($cfdi['serie'] ?? '').' '.($cfdi['folio'] ?? '')) ?: '—';
    $taxes = $cfdi['impuestos'];
    $local = $taxes['locales'];
    $timbre = $cfdi['timbre'];
@endphp
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $serieFolio }}</title>
    <style>
        @page { margin: 28px 30px 56px 30px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #1F2937; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .right { text-align: right; }
        .center { text-align: center; }
        .muted { color: #6B7280; }
        .strong { font-weight: bold; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 6px; line-height: 1.45; color: #374151; }
        .label { font-size: 6.8px; text-transform: uppercase; letter-spacing: 0.4px; color: #6B7280; }
        .issuer-name { font-size: 17px; font-weight: bold; color: {{ $accent }}; }
        .title-bar { background: {{ $accent }}; color: {{ $accentText }}; padding: 6px 10px; font-size: 13px; font-weight: bold; letter-spacing: 1px; }
        .box { border: 1px solid #D1D5DB; padding: 7px 9px; }
        .section-title { font-size: 7.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; color: {{ $accent }}; border-bottom: 1.5px solid {{ $accent }}; padding-bottom: 2px; margin-bottom: 4px; }
        .items th { background: {{ $accent }}; color: {{ $accentText }}; font-size: 7px; text-transform: uppercase; padding: 5px 5px; }
        .items td { border-bottom: 1px solid #E5E7EB; padding: 5px 5px; }
        .items .sub { font-size: 6.6px; color: #6B7280; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { background: {{ $accent }}; color: {{ $accentText }}; font-weight: bold; font-size: 10px; padding: 6px; }
        .words { border: 1px solid #D1D5DB; border-left: 3px solid {{ $accent }}; padding: 6px 9px; margin-top: 8px; }
        .footer { position: fixed; bottom: -34px; left: 0; right: 0; text-align: center; font-size: 7px; color: #6B7280; border-top: 1px solid #E5E7EB; padding-top: 5px; }
        .pagenum:before { content: counter(page); }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="footer">
        {{ __('cfdi.pdf.footer') }} &nbsp;·&nbsp; {{ __('cfdi.pdf.page') }} <span class="pagenum"></span>
    </div>

    {{-- 1. Header: the issuer of the invoice on the left, invoice identity on the right. The logo is the hotel's and
         only comes for its own (income) invoices; without it the header is the issuer written in the XML, never
         the hotel: on an expense invoice the issuer is the supplier. --}}
    @php $issuerName = $cfdi['emisor']['nombre'] ?? $cfdi['emisor']['rfc']; @endphp
    <table>
        <tr>
            <td style="width: 55%; padding-right: 14px;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $hotelName }}" style="max-width: 190px; max-height: 64px;">
                @else
                    <div class="issuer-name">{{ $issuerName }}</div>
                @endif
                <div style="margin-top: 7px;">
                    @if ($logo)
                        <div class="strong" style="font-size: 10px;">{{ $issuerName }}</div>
                    @endif
                    <div><span class="muted">{{ __('cfdi.pdf.rfc') }}:</span> {{ $cfdi['emisor']['rfc'] }}</div>
                    @if ($cfdi['emisor']['regimen_fiscal_label'])
                        <div><span class="muted">{{ __('cfdi.pdf.tax_regime') }}:</span> {{ $cfdi['emisor']['regimen_fiscal_label'] }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 45%;">
                <div class="title-bar">{{ $title }}</div>
                <table class="box" style="border-top: 0;">
                    <tr>
                        <td style="padding: 4px 9px 0 9px;"><div class="label">{{ __('cfdi.pdf.serie_folio') }}</div><div class="strong" style="font-size: 10px;">{{ $serieFolio }}</div></td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 9px 0 9px;"><div class="label">{{ __('cfdi.pdf.fiscal_folio') }}</div><div class="strong" style="font-size: 7.4px;">{{ $timbre['uuid'] }}</div></td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 9px 0 9px;"><div class="label">{{ __('cfdi.pdf.issued_at') }}</div>{{ $f->dateTime($cfdi['fecha']) }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 9px 6px 9px;"><div class="label">{{ __('cfdi.pdf.issued_in') }}</div>{{ $cfdi['lugar_expedicion'] ?? '—' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- 2. Receiver and voucher data --}}
    <table style="margin-top: 14px;">
        <tr>
            <td style="width: 52%; padding-right: 14px;">
                <div class="section-title">{{ __('cfdi.pdf.receiver') }}</div>
                <div class="strong" style="font-size: 9.5px;">{{ $cfdi['receptor']['nombre'] ?? '—' }}</div>
                <div><span class="muted">{{ __('cfdi.pdf.rfc') }}:</span> {{ $cfdi['receptor']['rfc'] }}</div>
                @if ($cfdi['receptor']['domicilio_fiscal'])
                    <div><span class="muted">{{ __('cfdi.pdf.fiscal_address') }}:</span> {{ $cfdi['receptor']['domicilio_fiscal'] }}</div>
                @endif
                @if ($cfdi['receptor']['regimen_fiscal_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.tax_regime') }}:</span> {{ $cfdi['receptor']['regimen_fiscal_label'] }}</div>
                @endif
                @if ($cfdi['receptor']['uso_cfdi_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.cfdi_use') }}:</span> {{ $cfdi['receptor']['uso_cfdi_label'] }}</div>
                @endif
            </td>
            <td style="width: 48%;">
                <div class="section-title">{{ __('cfdi.pdf.voucher_data') }}</div>
                @if ($cfdi['forma_pago_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.payment_form') }}:</span> {{ $cfdi['forma_pago_label'] }}</div>
                @endif
                @if ($cfdi['metodo_pago_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.payment_method') }}:</span> {{ $cfdi['metodo_pago_label'] }}</div>
                @endif
                <div><span class="muted">{{ __('cfdi.pdf.currency') }}:</span> {{ $currency }}@if ($cfdi['tipo_cambio']) &nbsp;({{ __('cfdi.pdf.exchange_rate') }}: {{ $cfdi['tipo_cambio'] }})@endif</div>
                @if ($cfdi['tipo_de_comprobante_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.voucher_type') }}:</span> {{ $cfdi['tipo_de_comprobante_label'] }}</div>
                @endif
                @if ($cfdi['exportacion_label'])
                    <div><span class="muted">{{ __('cfdi.pdf.export') }}:</span> {{ $cfdi['exportacion_label'] }}</div>
                @endif
                <div><span class="muted">{{ __('cfdi.pdf.version') }}:</span> {{ $cfdi['version'] }}</div>
            </td>
        </tr>
    </table>

    {{-- 3. Concepts --}}
    <table class="items" style="margin-top: 14px;">
        <thead>
            <tr>
                <th class="right" style="width: 7%;">{{ __('cfdi.pdf.quantity') }}</th>
                <th style="width: 10%; text-align: left;">{{ __('cfdi.pdf.unit') }}</th>
                <th style="width: 10%; text-align: left;">{{ __('cfdi.pdf.key') }}</th>
                <th style="text-align: left;">{{ __('cfdi.pdf.description') }}</th>
                <th class="right" style="width: 13%;">{{ __('cfdi.pdf.unit_price') }}</th>
                <th class="right" style="width: 11%;">{{ __('cfdi.pdf.discount') }}</th>
                <th class="right" style="width: 13%;">{{ __('cfdi.pdf.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cfdi['conceptos'] as $concept)
                <tr>
                    <td class="right">{{ $f->quantity($concept['cantidad']) }}</td>
                    <td>{{ $concept['unidad'] ?? $concept['clave_unidad'] }}@if ($concept['unidad'] && $concept['clave_unidad'])<div class="sub">{{ $concept['clave_unidad'] }}</div>@endif</td>
                    <td>{{ $concept['clave_prod_serv'] }}</td>
                    <td>
                        {{ $concept['descripcion'] }}
                        @if ($concept['no_identificacion'])
                            <div class="sub">{{ __('cfdi.pdf.key') }}: {{ $concept['no_identificacion'] }}</div>
                        @endif
                        @if ($concept['objeto_imp'] || $concept['traslados'] || $concept['retenciones'])
                            <div class="sub">
                                @if ($concept['objeto_imp']){{ __('cfdi.pdf.tax_object') }} {{ $concept['objeto_imp'] }}@endif
                                @foreach ($concept['traslados'] as $tax)
                                    &nbsp;· {{ $tax['impuesto_nombre'] }}@if ($tax['tasa_porcentaje'] !== null) {{ $f->percentage($tax['tasa_porcentaje']) }}@elseif ($tax['tipo_factor']) {{ $tax['tipo_factor'] }}@endif @if ($tax['importe'] !== null){{ $f->money($tax['importe']) }}@endif
                                @endforeach
                                @foreach ($concept['retenciones'] as $tax)
                                    &nbsp;· {{ __('cfdi.pdf.withheld_taxes') }} {{ $tax['impuesto_nombre'] }}@if ($tax['tasa_porcentaje'] !== null) {{ $f->percentage($tax['tasa_porcentaje']) }}@endif @if ($tax['importe'] !== null){{ $f->money($tax['importe']) }}@endif
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td class="right">{{ $f->money($concept['valor_unitario']) }}</td>
                    <td class="right">{{ $concept['descuento'] !== null ? $f->money($concept['descuento']) : '' }}</td>
                    <td class="right strong">{{ $f->money($concept['importe']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- 4. Totals and amount in words --}}
    <table class="keep" style="margin-top: 10px;">
        <tr>
            <td style="width: 52%;"></td>
            <td style="width: 48%;">
                <table class="totals">
                    <tr><td>{{ __('cfdi.pdf.subtotal') }}</td><td class="right">{{ $f->money($cfdi['sub_total']) }}</td></tr>
                    @if ($cfdi['descuento'] !== null && (float) $cfdi['descuento'] > 0)
                        <tr><td>{{ __('cfdi.pdf.discount') }}</td><td class="right">-{{ $f->money($cfdi['descuento']) }}</td></tr>
                    @endif
                    @foreach ($taxes['traslados'] as $tax)
                        <tr>
                            <td>{{ $tax['impuesto_nombre'] }}@if ($tax['tasa_porcentaje'] !== null) {{ $f->percentage($tax['tasa_porcentaje']) }}@elseif ($tax['tipo_factor']) ({{ $tax['tipo_factor'] }})@endif</td>
                            <td class="right">{{ $f->money($tax['importe']) }}</td>
                        </tr>
                    @endforeach
                    @foreach ($local['traslados'] as $tax)
                        <tr>
                            <td>{{ $tax['nombre'] }}@if ($tax['tasa'] !== null) {{ rtrim(rtrim(number_format((float) $tax['tasa'], 4, '.', ''), '0'), '.') }}%@endif <span class="muted">({{ __('cfdi.pdf.local_taxes') }})</span></td>
                            <td class="right">{{ $f->money($tax['importe']) }}</td>
                        </tr>
                    @endforeach
                    @foreach ($taxes['retenciones'] as $tax)
                        <tr>
                            <td>{{ __('cfdi.pdf.withheld_taxes') }}: {{ $tax['impuesto_nombre'] }}@if ($tax['tasa_porcentaje'] !== null) {{ $f->percentage($tax['tasa_porcentaje']) }}@endif</td>
                            <td class="right">-{{ $f->money($tax['importe']) }}</td>
                        </tr>
                    @endforeach
                    @foreach ($local['retenciones'] as $tax)
                        <tr>
                            <td>{{ __('cfdi.pdf.withheld_taxes') }}: {{ $tax['nombre'] }} <span class="muted">({{ __('cfdi.pdf.local_taxes') }})</span></td>
                            <td class="right">-{{ $f->money($tax['importe']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="grand"><td>{{ __('cfdi.pdf.total') }} {{ $currency }}</td><td class="right">{{ $f->money($cfdi['total']) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="words keep">
        <div class="label">{{ __('cfdi.pdf.amount_in_words') }}</div>
        <div class="strong" style="font-size: 9px;">{{ $cfdi['total_en_letra'] }}</div>
    </div>

    {{-- 5. Optional note from the hotel --}}
    @if ($note)
        <div class="box keep" style="margin-top: 8px;">
            <div class="label">{{ __('cfdi.pdf.note') }}</div>
            {!! nl2br(e($note)) !!}
        </div>
    @endif

    {{-- 6. Fiscal block: SAT QR, seals and original string --}}
    <table class="keep" style="margin-top: 14px; border-top: 1.5px solid {{ $accent }};">
        <tr>
            <td style="width: 118px; padding: 8px 10px 0 0;">
                <img src="{{ $qr }}" alt="QR" style="width: 108px; height: 108px;">
                <div class="muted center" style="font-size: 6px; width: 108px; margin-top: 2px;">{{ __('cfdi.pdf.verification_qr') }}</div>
            </td>
            <td style="padding-top: 8px;">
                <div class="label">{{ __('cfdi.pdf.cfd_seal') }}</div>
                <div class="mono">@foreach ($f->lines($timbre['sello_cfd'] ?? $cfdi['sello'], 104) as $line){{ $line }}<br>@endforeach</div>

                <div class="label" style="margin-top: 5px;">{{ __('cfdi.pdf.sat_seal') }}</div>
                <div class="mono">@foreach ($f->lines($timbre['sello_sat'], 104) as $line){{ $line }}<br>@endforeach</div>

                <table style="margin-top: 5px;">
                    <tr>
                        <td style="width: 50%;"><div class="label">{{ __('cfdi.pdf.sat_certificate') }}</div><span class="mono">{{ $timbre['no_certificado_sat'] }}</span></td>
                        <td style="width: 50%;">
                            <div class="label">{{ __('cfdi.pdf.stamped_at') }}</div>{{ $f->dateTime($timbre['fecha_timbrado']) }}
                            @if ($cfdi['no_certificado'])
                                <div class="label" style="margin-top: 3px;">{{ __('cfdi.pdf.issuer_certificate') }}</div><span class="mono">{{ $cfdi['no_certificado'] }}</span>
                            @endif
                        </td>
                    </tr>
                </table>

                <div class="label" style="margin-top: 5px;">{{ __('cfdi.pdf.original_string') }}</div>
                <div class="mono" style="word-break: break-all;">@foreach ($f->lines($cfdi['cadena_original'], 104) as $line){{ $line }}<br>@endforeach</div>
            </td>
        </tr>
    </table>
</body>
</html>
