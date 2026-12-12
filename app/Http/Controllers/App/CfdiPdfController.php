<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Exceptions\InvalidCfdiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\GenerateCfdiPdfRequest;
use App\Http\Requests\App\PreviewCfdiRequest;
use App\Http\Resources\CfdiPreviewResource;
use App\Models\User;
use App\Services\CfdiPdfService;
use App\Services\CfdiXmlParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Prints a stamped CFDI (PDF) from its XML. Front desk work (owners, managers and receptionists).
 * The XML is read from the upload in memory and never saved; the logo is the signed-in user's own hotel's.
 */
class CfdiPdfController extends Controller
{
    /**
     * Accent colors offered for the document; the first one is the brand color of the panel.
     *
     * @var list<array{value: string, label: string}>
     */
    private const PALETTES = [
        ['value' => CfdiPdfService::DEFAULT_ACCENT, 'label' => 'Bugambilia (color de Hotelito)'],
        ['value' => '#1F3A5F', 'label' => 'Azul marino'],
        ['value' => '#2F6B4F', 'label' => 'Verde bosque'],
        ['value' => '#374151', 'label' => 'Grafito'],
        ['value' => '#0F766E', 'label' => 'Turquesa'],
    ];

    public function index(Request $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('App/CfdiPdf/Index', [
            'hasLogo' => filled($user->hotel->logo_path),
            'palettes' => self::PALETTES,
            'defaultAccent' => CfdiPdfService::DEFAULT_ACCENT,
        ]);
    }

    public function preview(PreviewCfdiRequest $request, CfdiXmlParserService $parser): JsonResponse
    {
        return (new CfdiPreviewResource($this->parse($request, $parser)))->response();
    }

    public function generate(GenerateCfdiPdfRequest $request, CfdiXmlParserService $parser, CfdiPdfService $pdf): Response
    {
        /** @var User $user */
        $user = $request->user();
        $cfdi = $this->parse($request, $parser);

        $document = $pdf->render(
            $cfdi,
            $user->hotel,
            $request->boolean('include_logo'),
            $request->input('accent_color'),
            $request->input('footer_note'),
        );

        return response($document, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->fileName($cfdi)),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Reads the uploaded XML straight from the temporary upload; a CFDI that cannot be printed is a validation error.
     *
     * @return array<string, mixed>
     */
    private function parse(PreviewCfdiRequest $request, CfdiXmlParserService $parser): array
    {
        try {
            $cfdi = $parser->parse((string) file_get_contents($request->file('xml')->getRealPath()));
        } catch (InvalidCfdiException $exception) {
            throw ValidationException::withMessages(['xml' => $exception->getMessage()]);
        }

        // Told at the preview, so nobody gets as far as the button to learn the PDF cannot be made.
        if (count($cfdi['conceptos']) > CfdiPdfService::MAX_CONCEPTS) {
            throw ValidationException::withMessages(['xml' => __('cfdi.too_many_concepts', ['count' => count($cfdi['conceptos']), 'max' => CfdiPdfService::MAX_CONCEPTS])]);
        }

        return $cfdi;
    }

    /**
     * `{RFC_RECEPTOR}_{FOLIO_O_UUID}.pdf`, with only letters, digits, dashes and underscores.
     *
     * @param  array<string, mixed>  $cfdi
     */
    private function fileName(array $cfdi): string
    {
        $folio = filled($cfdi['folio']) ? trim(($cfdi['serie'] ?? '').$cfdi['folio']) : $cfdi['timbre']['uuid'];
        $clean = fn (string $text): string => preg_replace('/[^A-Za-z0-9_-]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text) ?? '';

        return $clean((string) $cfdi['receptor']['rfc']).'_'.$clean((string) $folio).'.pdf';
    }
}
