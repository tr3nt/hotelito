<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\InvalidCfdiException;
use App\Models\Hotel;
use App\Models\User;
use App\Services\Cfdi\AmountInWords;
use App\Services\CfdiPdfService;
use App\Services\CfdiXmlParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The printed version (PDF) of a stamped CFDI made from its XML: the safe parser, the numbers and the SAT verification
 * data, the PDF document with and without the hotel's logo, who can use it, and that nothing is saved.
 */
class CfdiPdfTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '6128396F-C09B-4EC6-8699-43C5F7E3B230';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    private function xml(string $version = '4.0'): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/cfdi/cfdi-{$version}.xml"));
    }

    private function upload(string $xml, string $name = 'factura.xml'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $xml);
    }

    private function parse(?string $xml = null): array
    {
        return app(CfdiXmlParserService::class)->parse($xml ?? $this->xml());
    }

    private function giveLogo(Hotel $hotel): string
    {
        $path = Storage::disk('public')->putFileAs("hotels/{$hotel->id}", UploadedFile::fake()->image('logo.png', 320, 120), 'logo_1.png');
        $hotel->update(['logo_path' => $path]);

        return $path;
    }

    private function generate(User $user, array $payload = [])
    {
        return $this->actingAs($user)->post(route('app.cfdi-pdf.generate'), ['xml' => $this->upload($this->xml()), ...$payload], ['Accept' => 'application/json']);
    }

    // ----------------------------------------------------------------------------------------------------
    // Parser
    // ----------------------------------------------------------------------------------------------------

    public function test_the_parser_reads_a_cfdi_4_0_with_all_its_data(): void
    {
        $cfdi = $this->parse();

        $this->assertSame('4.0', $cfdi['version']);
        $this->assertSame('A', $cfdi['serie']);
        $this->assertSame('1024', $cfdi['folio']);
        $this->assertSame('2026-12-10T14:30:00', $cfdi['fecha']);
        $this->assertSame('03', $cfdi['forma_pago']);
        $this->assertSame('PUE', $cfdi['metodo_pago']);
        $this->assertSame('MXN', $cfdi['moneda']);
        $this->assertNull($cfdi['tipo_cambio']);
        $this->assertSame('I', $cfdi['tipo_de_comprobante']);
        $this->assertSame('78550', $cfdi['lugar_expedicion']);
        $this->assertSame('01', $cfdi['exportacion']);
        $this->assertSame('3000.00', $cfdi['sub_total']);
        $this->assertSame('100.00', $cfdi['descuento']);
        $this->assertSame('3360.00', $cfdi['total']);
        $this->assertSame('30001000000500003416', $cfdi['no_certificado']);
        $this->assertNotEmpty($cfdi['sello']);

        $this->assertSame(['rfc' => 'POS010101AB1', 'nombre' => 'POSADA LOS ARCOS SA DE CV', 'regimen_fiscal' => '601', 'regimen_fiscal_label' => '601 - General de Ley Personas Morales'], $cfdi['emisor']);
        $this->assertSame('XAXX010101000', $cfdi['receptor']['rfc']);
        $this->assertSame('PUBLICO EN GENERAL', $cfdi['receptor']['nombre']);
        $this->assertSame('78550', $cfdi['receptor']['domicilio_fiscal']);
        $this->assertSame('616 - Sin obligaciones fiscales', $cfdi['receptor']['regimen_fiscal_label']);
        $this->assertSame('S01', $cfdi['receptor']['uso_cfdi']);
        $this->assertSame('S01 - Sin efectos fiscales', $cfdi['receptor']['uso_cfdi_label']);

        $this->assertCount(1, $cfdi['conceptos']);
        $concept = $cfdi['conceptos'][0];
        $this->assertSame('90111500', $concept['clave_prod_serv']);
        $this->assertSame('HAB-101', $concept['no_identificacion']);
        $this->assertSame('2', $concept['cantidad']);
        $this->assertSame('E48', $concept['clave_unidad']);
        $this->assertSame('Servicio', $concept['unidad']);
        $this->assertSame('Hospedaje habitación doble (2 noches) & desayuno', $concept['descripcion']);
        $this->assertSame('1500.00', $concept['valor_unitario']);
        $this->assertSame('3000.00', $concept['importe']);
        $this->assertSame('100.00', $concept['descuento']);
        $this->assertSame('02', $concept['objeto_imp']);
        $this->assertSame('IVA', $concept['traslados'][0]['impuesto_nombre']);
        $this->assertSame('16', $concept['traslados'][0]['tasa_porcentaje']);
        $this->assertSame('464.00', $concept['traslados'][0]['importe']);
        $this->assertSame('2900.00', $concept['traslados'][0]['base']);

        $this->assertSame('464.00', $cfdi['impuestos']['total_trasladados']);
        $this->assertSame('116.00', $cfdi['impuestos']['total_retenidos']);
        $this->assertSame('002', $cfdi['impuestos']['traslados'][0]['impuesto']);
        $this->assertSame('Tasa', $cfdi['impuestos']['traslados'][0]['tipo_factor']);
        $this->assertSame('116.00', $cfdi['impuestos']['retenciones'][0]['importe']);
        $this->assertSame('87.00', $cfdi['impuestos']['locales']['total_traslados']);
        $this->assertSame([['nombre' => 'ISH', 'tasa' => '3.00', 'importe' => '87.00']], $cfdi['impuestos']['locales']['traslados']);

        $this->assertSame(self::UUID, $cfdi['timbre']['uuid']);
        $this->assertSame('2026-12-10T14:31:05', $cfdi['timbre']['fecha_timbrado']);
        $this->assertSame('SPR190613I52', $cfdi['timbre']['rfc_prov_certif']);
        $this->assertSame('30001000000500003456', $cfdi['timbre']['no_certificado_sat']);
        $this->assertNotEmpty($cfdi['timbre']['sello_cfd']);
        $this->assertNotEmpty($cfdi['timbre']['sello_sat']);
    }

    public function test_the_parser_reads_a_cfdi_3_3_in_another_currency(): void
    {
        $cfdi = $this->parse($this->xml('3.3'));

        $this->assertSame('3.3', $cfdi['version']);
        $this->assertSame('USD', $cfdi['moneda']);
        $this->assertSame('19.5000', $cfdi['tipo_cambio']);
        $this->assertSame('04 - Tarjeta de crédito', $cfdi['forma_pago_label']);
        $this->assertSame('PPD - Pago en parcialidades o diferido', $cfdi['metodo_pago_label']);
        $this->assertSame('I - Ingreso', $cfdi['tipo_de_comprobante_label']);
        $this->assertSame('G03 - Gastos en general', $cfdi['receptor']['uso_cfdi_label']);
        $this->assertNull($cfdi['receptor']['regimen_fiscal']);
        $this->assertNull($cfdi['exportacion']);
        $this->assertSame('GOMA800101AB2', $cfdi['receptor']['rfc']);
        $this->assertSame('MIL CIENTO SESENTA DÓLARES 00/100 USD', $cfdi['total_en_letra']);
        $this->assertSame([], $cfdi['impuestos']['locales']['traslados']);
        $this->assertNull($cfdi['impuestos']['total_retenidos']);
    }

    public function test_the_parser_does_not_depend_on_the_prefix_the_issuer_chose(): void
    {
        $xml = str_replace(['cfdi:', 'xmlns:cfdi'], ['c:', 'xmlns:c'], $this->xml());

        $this->assertSame(self::UUID, $this->parse($xml)['timbre']['uuid']);
    }

    public function test_catalog_codes_show_their_description_and_unknown_ones_stay_as_they_came(): void
    {
        $known = $this->parse();
        $this->assertSame('03 - Transferencia electrónica de fondos', $known['forma_pago_label']);
        $this->assertSame('PUE - Pago en una sola exhibición', $known['metodo_pago_label']);
        $this->assertSame('01 - No aplica', $known['exportacion_label']);

        $xml = str_replace(['FormaPago="03"', 'MetodoPago="PUE"', 'UsoCFDI="S01"', 'RegimenFiscal="601"', 'TipoDeComprobante="I"'], ['FormaPago="77"', 'MetodoPago="XYZ"', 'UsoCFDI="ZZ9"', 'RegimenFiscal="999"', 'TipoDeComprobante="Q"'], $this->xml());
        $unknown = $this->parse($xml);

        $this->assertSame('77', $unknown['forma_pago_label']);
        $this->assertSame('XYZ', $unknown['metodo_pago_label']);
        $this->assertSame('ZZ9', $unknown['receptor']['uso_cfdi_label']);
        $this->assertSame('999', $unknown['emisor']['regimen_fiscal_label']);
        $this->assertSame('Q', $unknown['tipo_de_comprobante_label']);
    }

    public function test_the_sat_verification_url_follows_the_official_format(): void
    {
        $cfdi = $this->parse();
        $last8 = substr($cfdi['timbre']['sello_cfd'], -8);

        $this->assertSame(
            'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx?id='.self::UUID.'&re=POS010101AB1&rr=XAXX010101000&tt=0000003360.000000&fe='.$last8,
            $cfdi['qr_url'],
        );
        $this->assertSame(8, strlen($last8));
    }

    public function test_an_rfc_with_special_characters_cannot_break_the_verification_url(): void
    {
        $xml = str_replace('Rfc="POS010101AB1"', 'Rfc="A&amp;B010101AB1"', $this->xml());

        $url = $this->parse($xml)['qr_url'];

        $this->assertStringContainsString('&re=A%26B010101AB1&', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('A&B010101AB1', $query['re']);
        $this->assertSame(self::UUID, $query['id']);
    }

    public function test_the_original_string_of_the_sat_complement_is_built_from_the_stamp(): void
    {
        $cfdi = $this->parse();
        $stamp = $cfdi['timbre'];

        $this->assertSame(
            '||1.1|'.self::UUID.'|2026-12-10T14:31:05|SPR190613I52|'.$stamp['sello_cfd'].'|30001000000500003456||',
            $cfdi['cadena_original'],
        );

        $withLegend = $this->parse(str_replace('RfcProvCertif="SPR190613I52"', 'RfcProvCertif="SPR190613I52" Leyenda="Prueba"', $this->xml()));
        $this->assertStringContainsString('|SPR190613I52|Prueba|'.$stamp['sello_cfd'].'|', $withLegend['cadena_original']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function amounts(): array
    {
        return [
            'one thousand five hundred' => ['1500', 'MXN', 'MIL QUINIENTOS PESOS 00/100 M.N.'],
            'cents' => ['1160.50', 'MXN', 'MIL CIENTO SESENTA PESOS 50/100 M.N.'],
            'zero' => ['0', 'MXN', 'CERO PESOS 00/100 M.N.'],
            'one peso' => ['1', 'MXN', 'UN PESO 00/100 M.N.'],
            'twenty one' => ['21', 'MXN', 'VEINTIÚN PESOS 00/100 M.N.'],
            'thirty one' => ['31.01', 'MXN', 'TREINTA Y UN PESOS 01/100 M.N.'],
            'one hundred' => ['100', 'MXN', 'CIEN PESOS 00/100 M.N.'],
            'one hundred and one' => ['101', 'MXN', 'CIENTO UN PESOS 00/100 M.N.'],
            'twenty one thousand' => ['21000', 'MXN', 'VEINTIÚN MIL PESOS 00/100 M.N.'],
            'a million' => ['1000000', 'MXN', 'UN MILLÓN DE PESOS 00/100 M.N.'],
            'a million and a half' => ['1500000', 'MXN', 'UN MILLÓN QUINIENTOS MIL PESOS 00/100 M.N.'],
            'two million' => ['2000000', 'MXN', 'DOS MILLONES DE PESOS 00/100 M.N.'],
            'dollars' => ['15.5', 'USD', 'QUINCE DÓLARES 50/100 USD'],
            'euros' => ['3360', 'EUR', 'TRES MIL TRESCIENTOS SESENTA EUROS 00/100 EUR'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_the_amount_is_written_in_spanish_the_way_invoices_print_it(string $amount, string $currency, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::format($amount, $currency));
    }

    // ----------------------------------------------------------------------------------------------------
    // Hostile or wrong files
    // ----------------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidXml(): array
    {
        $cfdi = fn (string $from, string $to) => fn (string $xml): string => str_replace($from, $to, $xml);

        return [
            'empty' => ['', 'El archivo está vacío'],
            'not xml' => ['esto no es xml', 'no es un XML válido'],
            'broken xml' => ['<cfdi:Comprobante><cfdi:Emisor></cfdi:Comprobante>', 'no es un XML válido'],
            'another document' => ['<?xml version="1.0"?><factura><total>10</total></factura>', 'no es una factura CFDI'],
            'wrong namespace' => ['<?xml version="1.0"?><Comprobante xmlns="http://example.com/otro" Version="4.0" Total="10"/>', 'no es una factura CFDI'],
        ];
    }

    #[DataProvider('invalidXml')]
    public function test_an_invalid_xml_is_refused_with_a_clear_message(string $xml, string $message): void
    {
        $this->expectException(InvalidCfdiException::class);
        $this->expectExceptionMessage($message);

        $this->parse($xml);
    }

    public function test_a_cfdi_that_cannot_be_printed_is_refused(): void
    {
        $cases = [
            [str_replace('Version="4.0"', 'Version="3.2"', $this->xml()), 'versión 3.3 o 4.0'],
            [preg_replace('#<tfd:TimbreFiscalDigital.*?/>#s', '', $this->xml()), 'no está timbrada'],
            [preg_replace('#<cfdi:Emisor[^>]*/>#', '', $this->xml()), 'falta el nodo Emisor'],
            [preg_replace('#<cfdi:Receptor[^>]*/>#', '', $this->xml()), 'falta el nodo Receptor'],
            [preg_replace('#<cfdi:Conceptos>.*</cfdi:Conceptos>#s', '<cfdi:Conceptos/>', $this->xml()), 'no tiene conceptos'],
            [str_replace('Total="3360.00"', 'Total="mucho"', $this->xml()), 'Total válido'],
            [str_replace('Total="3360.00"', 'Total="1e9999"', $this->xml()), 'Total válido'],
            [str_replace('Total="3360.00"', 'Total="999999999999999999999"', $this->xml()), 'Total válido'],
            [str_replace('Total="3360.00"', 'Total="-10.00"', $this->xml()), 'Total válido'],
            [str_replace('Total="3360.00"', 'Total="1,160.00"', $this->xml()), 'Total válido'],
        ];

        foreach ($cases as [$xml, $message]) {
            try {
                $this->parse($xml);
                $this->fail("The XML should have been refused: {$message}");
            } catch (InvalidCfdiException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    public function test_the_parser_refuses_external_entities_and_never_reads_local_files(): void
    {
        file_put_contents(sys_get_temp_dir().'/cfdi_secret.txt', 'SECRETO-DEL-SERVIDOR');

        $xml = '<?xml version="1.0"?><!DOCTYPE cfdi:Comprobante [<!ENTITY xxe SYSTEM "file://'.sys_get_temp_dir().'/cfdi_secret.txt">]>'.
            str_replace('Nombre="PUBLICO EN GENERAL"', 'Nombre="&xxe;"', substr($this->xml(), strpos($this->xml(), '<cfdi:Comprobante')));

        try {
            $this->parse($xml);
            $this->fail('The XML with an external entity should have been refused.');
        } catch (InvalidCfdiException $exception) {
            $this->assertStringContainsString('DOCTYPE', $exception->getMessage());
            $this->assertStringNotContainsString('SECRETO', $exception->getMessage());
        } finally {
            @unlink(sys_get_temp_dir().'/cfdi_secret.txt');
        }
    }

    public function test_the_parser_refuses_entity_expansion_bombs_and_network_entities(): void
    {
        foreach ([
            '<?xml version="1.0"?><!DOCTYPE lolz [<!ENTITY lol "lol"><!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;">]><lolz>&lol2;</lolz>',
            '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY remote SYSTEM "http://127.0.0.1:9/evil">]><a>&remote;</a>',
            '<?xml version="1.0"?><!doctype a><a/>',
        ] as $xml) {
            try {
                $this->parse($xml);
                $this->fail('A document with a DOCTYPE should have been refused.');
            } catch (InvalidCfdiException $exception) {
                $this->assertStringContainsString('por seguridad', $exception->getMessage());
            }
        }
    }

    // ----------------------------------------------------------------------------------------------------
    // Screen and permissions
    // ----------------------------------------------------------------------------------------------------

    public function test_the_old_address_of_the_screen_lands_on_the_converter_tab(): void
    {
        foreach ([$this->owner, $this->manager, $this->receptionist] as $user) {
            $this->actingAs($user->fresh())
                ->get(route('app.cfdi-pdf.index'))
                ->assertRedirect(route('app.invoices.index', ['tab' => 'converter']));
        }
    }

    public function test_the_converter_tab_gets_what_the_screen_needs(): void
    {
        foreach ([$this->owner, $this->manager, $this->receptionist] as $user) {
            $this->actingAs($user->fresh())
                ->get(route('app.invoices.index', ['tab' => 'converter']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('App/Invoices/Index')
                    ->where('tab', 'converter')
                    ->where('hasLogo', false)
                    ->where('defaultAccent', '#C23B5A')
                    ->has('palettes', 5)
                    ->where('palettes.0.value', '#C23B5A'));
        }
    }

    public function test_the_converter_knows_whether_the_hotel_has_a_logo(): void
    {
        $this->giveLogo($this->hotelA);

        $this->actingAs($this->owner->fresh())
            ->get(route('app.invoices.index', ['tab' => 'converter']))
            ->assertInertia(fn (Assert $page) => $page->where('hasLogo', true));

        $this->actingAs($this->ownerB->fresh())
            ->get(route('app.invoices.index', ['tab' => 'converter']))
            ->assertInertia(fn (Assert $page) => $page->where('hasLogo', false));
    }

    public function test_housekeeping_gets_403_everywhere(): void
    {
        $this->actingAs($this->housekeeper)->get(route('app.cfdi-pdf.index'))->assertForbidden();
        $this->actingAs($this->housekeeper)->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($this->xml())])->assertForbidden();
        $this->actingAs($this->housekeeper)->postJson(route('app.cfdi-pdf.generate'), ['xml' => $this->upload($this->xml())])->assertForbidden();
    }

    public function test_a_visitor_who_is_not_signed_in_is_sent_to_the_login(): void
    {
        $this->get(route('app.cfdi-pdf.index'))->assertRedirect(route('login'));
        $this->post(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($this->xml())])->assertRedirect(route('login'));
        $this->post(route('app.cfdi-pdf.generate'), ['xml' => $this->upload($this->xml())])->assertRedirect(route('login'));
    }

    // ----------------------------------------------------------------------------------------------------
    // Preview
    // ----------------------------------------------------------------------------------------------------

    public function test_the_preview_returns_the_summary_of_the_invoice(): void
    {
        $this->actingAs($this->receptionist)
            ->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($this->xml())])
            ->assertOk()
            ->assertExactJson([
                'version' => '4.0',
                'uuid' => self::UUID,
                'serie' => 'A',
                'folio' => '1024',
                'fecha' => '2026-12-10T14:30:00',
                'tipo_de_comprobante_label' => 'I - Ingreso',
                'moneda' => 'MXN',
                'total' => 3360,
                'total_en_letra' => 'TRES MIL TRESCIENTOS SESENTA PESOS 00/100 M.N.',
                'emisor' => ['rfc' => 'POS010101AB1', 'nombre' => 'POSADA LOS ARCOS SA DE CV'],
                'receptor' => ['rfc' => 'XAXX010101000', 'nombre' => 'PUBLICO EN GENERAL'],
                'conceptos' => [
                    ['descripcion' => 'Hospedaje habitación doble (2 noches) & desayuno', 'cantidad' => '2', 'importe' => 3000],
                ],
            ]);
    }

    public function test_an_invoice_with_an_impossible_total_is_a_422_never_a_server_error(): void
    {
        foreach (['1e9999', '999999999999999999999', 'NaN', '-1'] as $total) {
            $xml = str_replace('Total="3360.00"', 'Total="'.$total.'"', $this->xml());

            foreach (['preview', 'generate'] as $action) {
                $this->actingAs($this->owner)
                    ->postJson(route("app.cfdi-pdf.{$action}"), ['xml' => $this->upload($xml)])
                    ->assertUnprocessable()
                    ->assertJsonPath('errors.xml.0', fn (string $text): bool => str_contains($text, 'Total válido'));
            }
        }
    }

    public function test_an_invoice_with_too_many_concepts_is_refused_instead_of_running_out_of_memory(): void
    {
        preg_match('#<cfdi:Concepto .*?</cfdi:Concepto>#s', $this->xml(), $concept);
        $withConcepts = fn (int $count): string => str_replace($concept[0], str_repeat($concept[0], $count), $this->xml());

        $this->actingAs($this->owner)->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($withConcepts(CfdiPdfService::MAX_CONCEPTS))])
            ->assertOk()
            ->assertJsonCount(CfdiPdfService::MAX_CONCEPTS, 'conceptos');

        foreach (['preview', 'generate'] as $action) {
            $this->actingAs($this->owner)->postJson(route("app.cfdi-pdf.{$action}"), ['xml' => $this->upload($withConcepts(CfdiPdfService::MAX_CONCEPTS + 1))])
                ->assertUnprocessable()
                ->assertJsonPath('errors.xml.0', fn (string $text): bool => str_contains($text, '151 conceptos') && str_contains($text, 'hasta 150'));
        }
    }

    public function test_the_preview_never_returns_seals_or_certificates(): void
    {
        $content = $this->actingAs($this->owner)
            ->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($this->xml())])
            ->assertOk()
            ->getContent();

        $cfdi = $this->parse();

        $this->assertStringNotContainsString(substr($cfdi['sello'], 0, 40), $content);
        $this->assertStringNotContainsString($cfdi['timbre']['sello_sat'], $content);
        $this->assertStringNotContainsString('30001000000500003416', $content);
    }

    /**
     * @return array<string, array{callable(self): array<string, mixed>, string, string}>
     */
    public static function badUploads(): array
    {
        return [
            'no file' => [fn () => [], 'xml', 'Elige el archivo XML de tu factura.'],
            'not a cfdi' => [fn (self $t) => ['xml' => $t->upload('<?xml version="1.0"?><nota>hola</nota>')], 'xml', 'no es una factura CFDI'],
            'broken xml' => [fn (self $t) => ['xml' => $t->upload('no es xml')], 'xml', 'no es un XML válido'],
            'empty file' => [fn (self $t) => ['xml' => $t->upload('')], 'xml', 'El archivo está vacío'],
            'external entity' => [fn (self $t) => ['xml' => $t->upload('<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>')], 'xml', 'por seguridad'],
            'wrong extension' => [fn (self $t) => ['xml' => $t->upload($t->xml(), 'factura.pdf')], 'xml', 'El archivo debe ser un XML'],
            'too big' => [fn (self $t) => ['xml' => UploadedFile::fake()->create('factura.xml', 2049)], 'xml', 'máximo 2 MB'],
        ];
    }

    /**
     * @param  callable(self): array<string, mixed>  $payload
     */
    #[DataProvider('badUploads')]
    public function test_a_file_that_is_not_a_valid_cfdi_gets_a_422_with_a_clear_message(callable $payload, string $field, string $message): void
    {
        foreach (['preview', 'generate'] as $action) {
            $this->actingAs($this->owner)
                ->postJson(route("app.cfdi-pdf.{$action}"), $payload($this))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field)
                ->assertJsonPath('errors.xml.0', fn (string $text): bool => str_contains($text, $message));
        }
    }

    // ----------------------------------------------------------------------------------------------------
    // The PDF
    // ----------------------------------------------------------------------------------------------------

    public function test_the_pdf_is_generated_without_a_logo(): void
    {
        $response = $this->generate($this->owner)->assertOk();

        $this->assertStringStartsWith('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('%%EOF', $response->getContent());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('XAXX010101000_A1024.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_pdf_is_generated_with_the_logo_of_the_hotel(): void
    {
        $this->giveLogo($this->hotelA);

        $withLogo = $this->generate($this->owner->fresh(), ['include_logo' => '1'])->assertOk();
        $withoutLogo = $this->generate($this->owner->fresh(), ['include_logo' => '0'])->assertOk();

        $this->assertStringStartsWith('%PDF-', $withLogo->getContent());
        $this->assertStringStartsWith('%PDF-', $withoutLogo->getContent());
        // The logo is an image inside the document.
        $this->assertGreaterThan(strlen($withoutLogo->getContent()), strlen($withLogo->getContent()));
    }

    public function test_every_role_that_can_use_the_section_generates_the_pdf(): void
    {
        foreach ([$this->manager, $this->receptionist] as $user) {
            $this->generate($user->fresh(), ['include_logo' => '1', 'accent_color' => '#1F3A5F', 'footer_note' => 'Reserva RES-0042'])->assertOk();
        }
    }

    public function test_the_file_name_uses_the_receiver_and_the_folio_or_the_uuid(): void
    {
        $this->assertSame('GOMA800101AB2_B77.pdf', $this->downloadName($this->xml('3.3')));

        $withoutFolio = str_replace([' Serie="A"', ' Folio="1024"'], '', $this->xml());
        $this->assertSame('XAXX010101000_'.self::UUID.'.pdf', $this->downloadName($withoutFolio));

        $hostile = str_replace('Rfc="XAXX010101000"', 'Rfc="../../etc/pa&amp;ss"', $this->xml());
        $this->assertSame('etcpass_A1024.pdf', $this->downloadName($hostile));
    }

    private function downloadName(string $xml): string
    {
        $response = $this->actingAs($this->owner)
            ->post(route('app.cfdi-pdf.generate'), ['xml' => $this->upload($xml)], ['Accept' => 'application/json'])
            ->assertOk();

        preg_match('/filename="?([^";]+)"?/', (string) $response->headers->get('Content-Disposition'), $match);

        return $match[1];
    }

    public function test_the_options_of_the_pdf_are_validated(): void
    {
        foreach ([
            ['accent_color' => 'rojo', 'accent_color'],
            ['accent_color' => '#12345', 'accent_color'],
            ['accent_color' => '#GGGGGG', 'accent_color'],
            ['accent_color' => 'javascript:alert(1)', 'accent_color'],
            ['footer_note' => str_repeat('a', 301), 'footer_note'],
            ['include_logo' => 'quizás', 'include_logo'],
        ] as $case) {
            $field = array_pop($case);

            $this->generate($this->owner, $case)->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->generate($this->owner, ['accent_color' => '#0f766e', 'footer_note' => str_repeat('a', 300)])->assertOk();
    }

    // ----------------------------------------------------------------------------------------------------
    // The document itself
    // ----------------------------------------------------------------------------------------------------

    private function html(Hotel $hotel, bool $includeLogo = true, ?string $accent = null, ?string $note = null, ?array $cfdi = null): string
    {
        return view('pdf.cfdi-invoice', app(CfdiPdfService::class)->viewData($cfdi ?? $this->parse(), $hotel, $includeLogo, $accent, $note))->render();
    }

    public function test_the_logo_goes_inside_the_document_as_a_data_uri(): void
    {
        $this->giveLogo($this->hotelA);

        $html = $this->html($this->hotelA->fresh());

        $this->assertMatchesRegularExpression('#<img src="data:image/png;base64,[A-Za-z0-9+/=]+" alt="Posada Los Arcos"#', $html);
        // Nothing is ever downloaded while the PDF is made.
        $this->assertDoesNotMatchRegularExpression('#<img[^>]+src="https?:#i', $html);
        $this->assertStringNotContainsString('class="issuer-name"', $html);
    }

    public function test_without_a_logo_the_header_is_the_issuer_written_in_the_xml(): void
    {
        $html = $this->html($this->hotelA);

        $this->assertStringContainsString('class="issuer-name">POSADA LOS ARCOS SA DE CV</div>', $html);
        $this->assertStringNotContainsString('alt="Posada Los Arcos"', $html);
    }

    public function test_the_header_never_shows_the_name_of_the_hotel_over_the_issuer_of_another_company(): void
    {
        $supplier = str_replace(['Rfc="POS010101AB1"', 'Nombre="POSADA LOS ARCOS SA DE CV"'], ['Rfc="BCE010101AA1"', 'Nombre="BLANCOS DEL CENTRO SA DE CV"'], $this->xml());

        $html = $this->html($this->hotelA, cfdi: $this->parse($supplier));

        $this->assertStringContainsString('class="issuer-name">BLANCOS DEL CENTRO SA DE CV</div>', $html);
        $this->assertStringContainsString('BCE010101AA1', $html);
        $this->assertStringNotContainsString('Posada Los Arcos', $html);
    }

    public function test_an_issuer_without_a_name_is_shown_by_its_rfc_never_as_the_hotel(): void
    {
        $nameless = str_replace(' Nombre="POSADA LOS ARCOS SA DE CV"', '', $this->xml());

        $html = $this->html($this->hotelA, cfdi: $this->parse($nameless));

        $this->assertStringContainsString('class="issuer-name">POS010101AB1</div>', $html);
        $this->assertStringNotContainsString('Posada Los Arcos', $html);
    }

    public function test_a_logo_is_not_used_when_the_person_turns_it_off(): void
    {
        $this->giveLogo($this->hotelA);

        $html = $this->html($this->hotelA->fresh(), includeLogo: false);

        $this->assertStringNotContainsString('alt="Posada Los Arcos"', $html);
        $this->assertStringContainsString('class="issuer-name">POSADA LOS ARCOS SA DE CV</div>', $html);
    }

    public function test_a_missing_logo_file_falls_back_to_the_name(): void
    {
        $this->hotelA->update(['logo_path' => 'hotels/'.$this->hotelA->id.'/logo_borrado.png']);

        $this->assertStringContainsString('class="issuer-name">POSADA LOS ARCOS SA DE CV</div>', $this->html($this->hotelA->fresh()));
    }

    public function test_the_pdf_only_uses_the_logo_of_the_hotel_of_the_signed_in_user(): void
    {
        $this->giveLogo($this->hotelA);

        // Hotel B has no logo: it must not get the one of hotel A, whatever the request says.
        $this->actingAs($this->ownerB->fresh())
            ->post(route('app.cfdi-pdf.generate'), ['xml' => $this->upload($this->xml()), 'include_logo' => '1', 'hotel_id' => $this->hotelA->id, 'logo_path' => $this->hotelA->logo_path], ['Accept' => 'application/json'])
            ->assertOk();

        $html = $this->html($this->hotelB);

        // Hotel B has no logo and its name is never printed: the header is the issuer of the invoice.
        $this->assertStringContainsString('class="issuer-name">POSADA LOS ARCOS SA DE CV</div>', $html);
        $this->assertStringNotContainsString('Hotel Boutique Casa Bugambilia', $html);
        $this->assertStringNotContainsString('data:image/png', str_replace($this->qrDataUri($html), '', $html));
    }

    private function qrDataUri(string $html): string
    {
        preg_match('#data:image/svg\+xml;base64,[A-Za-z0-9+/=]+#', $html, $match);

        return $match[0] ?? '';
    }

    public function test_the_document_has_the_sat_qr_the_seals_and_the_legal_footer(): void
    {
        $cfdi = $this->parse();
        $html = $this->html($this->hotelA);

        $qr = $this->qrDataUri($html);
        $this->assertNotSame('', $qr);
        $this->assertStringContainsString('<svg', (string) base64_decode(substr($qr, strlen('data:image/svg+xml;base64,'))));

        $this->assertStringContainsString(self::UUID, $html);
        $this->assertStringContainsString('Sello digital del CFDI', $html);
        $this->assertStringContainsString('Sello digital del SAT', $html);
        $this->assertStringContainsString('Cadena original del complemento de certificación digital del SAT', $html);
        $this->assertStringContainsString('30001000000500003456', $html);
        $this->assertStringContainsString(substr($cfdi['timbre']['sello_sat'], 0, 60), $html);
        $this->assertStringContainsString('||1.1|'.self::UUID.'|2026-12-10T14:31:05|', $html);
        $this->assertStringContainsString('Este documento es una representación impresa de un CFDI', $html);
    }

    public function test_the_document_shows_the_amounts_taxes_and_the_total_in_words(): void
    {
        $html = $this->html($this->hotelA);

        foreach (['FACTURA', 'A 1024', '10/12/2026 14:30:00', '78550', '$3,000.00', '-$100.00', 'IVA 16%', '$464.00', 'ISH 3%', '$87.00', 'Impuestos retenidos: IVA', '-$116.00', '$3,360.00', 'TRES MIL TRESCIENTOS SESENTA PESOS 00/100 M.N.', '03 - Transferencia electrónica de fondos', 'PUE - Pago en una sola exhibición', 'S01 - Sin efectos fiscales', '601 - General de Ley Personas Morales'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
    }

    public function test_the_note_is_shown_and_everything_typed_or_read_is_escaped(): void
    {
        $xml = str_replace('Nombre="PUBLICO EN GENERAL"', 'Nombre="&lt;script&gt;alert(1)&lt;/script&gt;"', $this->xml());

        $html = $this->html($this->hotelA, note: "Reserva RES-0042\n<img src=x onerror=alert(1)>", cfdi: $this->parse($xml));

        $this->assertStringContainsString('Reserva RES-0042<br />', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('Hospedaje habitación doble (2 noches) &amp; desayuno', $html);
    }

    public function test_without_a_note_there_is_no_note_block(): void
    {
        $this->assertStringNotContainsString('class="label">Nota</div>', $this->html($this->hotelA));
        $this->assertStringNotContainsString('class="label">Nota</div>', $this->html($this->hotelA, note: '   '));
        $this->assertStringContainsString('class="label">Nota</div>', $this->html($this->hotelA, note: 'Hola'));
    }

    public function test_the_accent_color_is_applied_and_an_invalid_one_falls_back_to_the_brand_color(): void
    {
        $this->assertStringContainsString('background: #1F3A5F; color: #FFFFFF;', $this->html($this->hotelA, accent: '#1f3a5f'));
        // A light color gets dark text so the title stays readable.
        $this->assertStringContainsString('background: #FDE68A; color: #1F2937;', $this->html($this->hotelA, accent: '#FDE68A'));
        $this->assertStringContainsString('#C23B5A', $this->html($this->hotelA, accent: 'red; } body { display:none'));
        $this->assertStringNotContainsString('display:none', $this->html($this->hotelA, accent: 'red; } body { display:none'));
    }

    public function test_a_credit_note_is_titled_as_such(): void
    {
        $xml = str_replace('TipoDeComprobante="I"', 'TipoDeComprobante="E"', $this->xml());

        $this->assertStringContainsString('NOTA DE CRÉDITO', $this->html($this->hotelA, cfdi: $this->parse($xml)));
    }

    // ----------------------------------------------------------------------------------------------------
    // Privacy
    // ----------------------------------------------------------------------------------------------------

    public function test_the_xml_is_never_stored(): void
    {
        $this->giveLogo($this->hotelA);
        $publicFiles = Storage::disk('public')->allFiles();

        $this->actingAs($this->owner->fresh())->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload($this->xml())])->assertOk();
        $this->generate($this->owner->fresh(), ['include_logo' => '1'])->assertOk();
        $this->generate($this->owner->fresh())->assertOk();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame($publicFiles, Storage::disk('public')->allFiles());
    }
}
