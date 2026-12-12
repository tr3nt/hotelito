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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The quick converter: prints a stamped CFDI (PDF) from its XML without keeping it (`can:access_invoices`).
 * The XML is read from the upload in memory and never saved; the logo is the signed-in user's own hotel's.
 */
class CfdiPdfController extends Controller
{
    /**
     * The converter now lives in a tab of the invoices screen; old links keep working.
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('app.invoices.index', ['tab' => 'converter']);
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
     * @param  array<string, mixed>  $cfdi
     */
    private function fileName(array $cfdi): string
    {
        $folio = filled($cfdi['folio']) ? trim(($cfdi['serie'] ?? '').$cfdi['folio']) : $cfdi['timbre']['uuid'];

        return CfdiPdfService::fileName($cfdi['receptor']['rfc'], $folio, 'pdf');
    }
}
