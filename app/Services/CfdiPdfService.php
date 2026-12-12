<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Hotel;
use App\Services\Cfdi\CfdiFormatter;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Makes the printed version (PDF) of a parsed CFDI: the hotel's logo, the SAT verification QR and the fiscal seals.
 *
 * Images go inside the document as base64 (DomPDF never downloads anything), and the QR is an SVG, so neither
 * `imagick` nor remote access is needed.
 */
class CfdiPdfService
{
    /** Hotelito's bugambilia, the brand color of the panel. */
    public const DEFAULT_ACCENT = '#C23B5A';

    /**
     * Most concepts the printed version supports. DomPDF keeps the whole document in memory: around 150 concepts it
     * already uses most of the 128 MB a web request usually gets, and a few hundred end in a fatal error.
     * Hotel invoices have a handful of lines (the largest of 2,066 real ones had 46).
     */
    public const MAX_CONCEPTS = 150;

    /**
     * Accent colors offered for the document; the first one is the brand color of the panel.
     *
     * @var list<array{value: string, label: string}>
     */
    public const ACCENT_PALETTES = [
        ['value' => self::DEFAULT_ACCENT, 'label' => 'Bugambilia (color de Hotelito)'],
        ['value' => '#1F3A5F', 'label' => 'Azul marino'],
        ['value' => '#2F6B4F', 'label' => 'Verde bosque'],
        ['value' => '#374151', 'label' => 'Grafito'],
        ['value' => '#0F766E', 'label' => 'Turquesa'],
    ];

    private const LOGO_MAX_WIDTH = 480;

    private const LOGO_MAX_HEIGHT = 160;

    /**
     * @param  array<string, mixed>  $cfdi  The result of `CfdiXmlParserService::parse()`.
     */
    public function render(array $cfdi, Hotel $hotel, bool $includeLogo, ?string $accentColor, ?string $note): string
    {
        return Pdf::loadView('pdf.cfdi-invoice', $this->viewData($cfdi, $hotel, $includeLogo, $accentColor, $note))
            ->setPaper('letter')
            // Only the characters used are embedded from each font, so the file stays small.
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'enable_font_subsetting' => true])
            ->output();
    }

    /**
     * @param  array<string, mixed>  $cfdi
     * @return array<string, mixed>
     */
    public function viewData(array $cfdi, Hotel $hotel, bool $includeLogo, ?string $accentColor, ?string $note): array
    {
        $accent = $accentColor !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $accentColor) === 1 ? strtoupper($accentColor) : self::DEFAULT_ACCENT;

        return [
            'cfdi' => $cfdi,
            // Only the alternative text of the hotel's own logo: it is never printed as the issuer of an invoice.
            'hotelName' => $hotel->name,
            'logo' => $includeLogo ? $this->logoDataUri($hotel) : null,
            'accent' => $accent,
            'accentText' => $this->readableTextOn($accent),
            'note' => $note === null || trim($note) === '' ? null : trim($note),
            'qr' => $this->qrDataUri((string) $cfdi['qr_url']),
            'f' => new CfdiFormatter,
        ];
    }

    /**
     * The logo of the hotel as a PNG `data:` URI, scaled down so the document stays light. Null when the hotel has no
     * logo or the file cannot be read: the header then shows the name of the hotel.
     */
    private function logoDataUri(Hotel $hotel): ?string
    {
        if (blank($hotel->logo_path)) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($hotel->logo_path)) {
            return null;
        }

        try {
            $image = @imagecreatefromstring($disk->get($hotel->logo_path));

            if ($image === false) {
                return null;
            }

            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, self::LOGO_MAX_WIDTH / $width, self::LOGO_MAX_HEIGHT / $height);
            $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

            // Keeps the transparency of PNG and WebP logos.
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 255, 255, 255, 127));
            imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

            ob_start();
            imagepng($target);
            $png = (string) ob_get_clean();
        } catch (Throwable) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function qrDataUri(string $url): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'drawLightModules' => false,
            'connectPaths' => true,
        ])))->render($url);
    }

    /**
     * White or near-black, whichever reads better on the accent color.
     */
    private function readableTextOn(string $hex): string
    {
        [$red, $green, $blue] = array_map(
            fn (string $channel): float => hexdec($channel) / 255,
            str_split(ltrim($hex, '#'), 2),
        );
        $luminance = 0.299 * $red + 0.587 * $green + 0.114 * $blue;

        return $luminance > 0.6 ? '#1F2937' : '#FFFFFF';
    }

    /**
     * `{RFC}_{FOLIO_O_UUID}.{extension}`, with only letters, digits, dashes and underscores so it is safe in any system.
     */
    public static function fileName(?string $rfc, ?string $reference, string $extension): string
    {
        $clean = fn (string $text): string => preg_replace('/[^A-Za-z0-9_-]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text) ?? '';

        return $clean((string) $rfc).'_'.$clean((string) $reference).'.'.$extension;
    }
}
