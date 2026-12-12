<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Invoices\StoreCfdiInvoiceAction;
use App\Enums\CfdiInvoiceType;
use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Exceptions\InvalidCfdiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ListCfdiInvoicesRequest;
use App\Http\Requests\App\StoreCfdiInvoiceRequest;
use App\Http\Resources\CfdiInvoiceResource;
use App\Models\CfdiInvoice;
use App\Models\User;
use App\Services\CfdiPdfService;
use App\Services\CfdiXmlParserService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The hotel's stored CFDI: income (issued) and expense (received), and the quick converter tab.
 * Everyone who can open the module sees the income tab; expense invoices and deleting need `manage_invoices`.
 * `{cfdiInvoice}` resolves through the hotel scope, so another hotel's invoice is a 404.
 */
class CfdiInvoiceController extends Controller
{
    private const PER_PAGE = 15;

    public function index(ListCfdiInvoicesRequest $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tab = $request->input('tab', CfdiInvoiceType::Income->value);

        $props = [
            'tab' => $tab,
            'filters' => [
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
                'search' => $request->input('search'),
            ],
            'canManage' => $user->can(Permission::ManageInvoices->value),
            'invoices' => [],
            'pagination' => null,
            'totals' => null,
            // The quick converter.
            'hasLogo' => filled($user->hotel->logo_path),
            'palettes' => CfdiPdfService::ACCENT_PALETTES,
            'defaultAccent' => CfdiPdfService::DEFAULT_ACCENT,
        ];

        if ($tab !== 'converter') {
            $type = CfdiInvoiceType::from($tab);
            $filtered = $this->filtered($user, $type, $request);

            // Only the data of each row: the XML of an invoice can weigh up to 2 MB and is never read for a list.
            $page = (clone $filtered)
                ->select(CfdiInvoice::METADATA_COLUMNS)
                ->with('reservation:id,code')
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString();

            $props['invoices'] = CfdiInvoiceResource::collection($page)->resolve($request);
            $props['pagination'] = [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ];
            $props['totals'] = $this->totals($filtered);
        }

        return Inertia::render('App/Invoices/Index', $props);
    }

    public function store(StoreCfdiInvoiceRequest $request, StoreCfdiInvoiceAction $store): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $invoice = $store->handle(
            $user,
            (string) file_get_contents($request->file('xml')->getRealPath()),
            CfdiInvoiceType::from($request->string('type')->toString()),
            $request->filled('reservation_id') ? $request->integer('reservation_id') : null,
            $request->input('notes'),
        );

        $invoice->load('reservation:id,code');

        $message = $invoice->reservation === null
            ? __('invoices.created', ['reference' => $invoice->reference()])
            : __('invoices.created_for_reservation', ['reference' => $invoice->reference(), 'code' => $invoice->reservation->code]);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'invoice' => (new CfdiInvoiceResource($invoice))->resolve($request)], 201);
        }

        return back(fallback: route('app.invoices.index'))->with('success', $message);
    }

    /**
     * The XML exactly as it was uploaded, so the SAT can still validate it.
     */
    public function downloadXml(Request $request, CfdiInvoice $cfdiInvoice): Response
    {
        $this->authorizeFor($request, $cfdiInvoice);

        return response($cfdiInvoice->xml_content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => $this->disposition($cfdiInvoice, 'xml', HeaderUtils::DISPOSITION_ATTACHMENT),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The printed version, made on the spot from the stored XML and shown in the browser (`inline`), not saved.
     * Income invoices carry the hotel's current logo.
     */
    public function downloadPdf(Request $request, CfdiInvoice $cfdiInvoice, CfdiXmlParserService $parser, CfdiPdfService $pdf): Response|RedirectResponse
    {
        $this->authorizeFor($request, $cfdiInvoice);

        /** @var User $user */
        $user = $request->user();

        try {
            $cfdi = $parser->parse($cfdiInvoice->xml_content);
        } catch (InvalidCfdiException) {
            return $this->cannotPrint(__('invoices.pdf_unreadable'));
        }

        // DomPDF keeps the whole document in memory: a huge invoice would end in a fatal error.
        if (count($cfdi['conceptos']) > CfdiPdfService::MAX_CONCEPTS) {
            return $this->cannotPrint(__('invoices.pdf_too_many_concepts'));
        }

        // The hotel's logo goes only on the invoices the hotel issued. On an expense invoice the issuer is the supplier.
        $withLogo = $cfdiInvoice->type === CfdiInvoiceType::Income;

        return response($pdf->render($cfdi, $user->hotel, $withLogo, null, null), 200, [
            'Content-Type' => 'application/pdf',
            // Inline: the browser shows the PDF (in the new tab the screen opens) and the person saves it if they want to.
            'Content-Disposition' => $this->disposition($cfdiInvoice, 'pdf', HeaderUtils::DISPOSITION_INLINE),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Removes the invoice. A reservation that was marked as invoiced with it goes back to "pending".
     */
    public function destroy(Request $request, CfdiInvoice $cfdiInvoice): RedirectResponse
    {
        $this->authorizeFor($request, $cfdiInvoice);

        $code = DB::transaction(function () use ($cfdiInvoice): ?string {
            $reservation = $cfdiInvoice->reservation;

            if ($reservation !== null && $reservation->requires_invoice) {
                $reservation->invoice_status = InvoiceStatus::Pending;
                $reservation->invoice_folio = null;
                $reservation->invoiced_at = null;
                $reservation->save();
            }

            $cfdiInvoice->delete();

            return $reservation?->requires_invoice ? $reservation->code : null;
        });

        return back(fallback: route('app.invoices.index'))->with('success', $code === null
            ? __('invoices.deleted', ['reference' => $cfdiInvoice->reference()])
            : __('invoices.deleted_pending', ['reference' => $cfdiInvoice->reference(), 'code' => $code]));
    }

    /**
     * Expense invoices are only for who manages invoices (a receptionist gets a 403, as if the tab did not exist).
     */
    private function authorizeFor(Request $request, CfdiInvoice $invoice): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_if($invoice->type === CfdiInvoiceType::Expense && ! $user->can(Permission::ManageInvoices->value), 403);
    }

    /**
     * @return Builder<CfdiInvoice>
     */
    private function filtered(User $user, CfdiInvoiceType $type, Request $request): Builder
    {
        $timezone = $user->hotel->timezone;
        $from = $request->filled('date_from') ? CarbonImmutable::parse($request->string('date_from')->toString(), $timezone)->startOfDay()->utc() : null;
        $to = $request->filled('date_to') ? CarbonImmutable::parse($request->string('date_to')->toString(), $timezone)->endOfDay()->utc() : null;
        $words = preg_split('/\s+/', trim((string) $request->input('search')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return CfdiInvoice::query()
            ->where('type', $type)
            ->when($from !== null, fn (Builder $query) => $query->where('issued_at', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('issued_at', '<=', $to))
            // Every word must be in at least one of these, so «Ana 1024» finds the folio of Ana in any order.
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->where(function (Builder $query) use ($word): void {
                        foreach (['receptor_name', 'receptor_rfc', 'emisor_name', 'emisor_rfc', 'uuid', 'serie', 'folio'] as $column) {
                            $query->orWhere($column, 'like', '%'.$word.'%');
                        }
                    });
                }
            });
    }

    /**
     * How many invoices the filters match and what they add up to. Amounts in different currencies are not added together.
     *
     * @param  Builder<CfdiInvoice>  $filtered
     * @return array{count: int, total: float, mixed_currencies: bool, by_currency: list<array{currency: string, count: int, total: float}>}
     */
    private function totals(Builder $filtered): array
    {
        $rows = (clone $filtered)
            ->selectRaw('currency, count(*) as invoices_count, sum(total) as total_sum')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        return [
            'count' => (int) $rows->sum('invoices_count'),
            'total' => round((float) $rows->sum('total_sum'), 2),
            'mixed_currencies' => $rows->count() > 1,
            'by_currency' => $rows->map(fn ($row): array => [
                'currency' => (string) $row->currency,
                'count' => (int) $row->invoices_count,
                'total' => round((float) $row->total_sum, 2),
            ])->values()->all(),
        ];
    }

    /**
     * `attachment` makes the browser save the file (the XML); `inline` makes it show it (the PDF). Either way the file
     * keeps the name `{RFC}_{FOLIO_O_UUID}.{extension}` for when it is saved.
     */
    private function disposition(CfdiInvoice $invoice, string $extension, string $disposition): string
    {
        return HeaderUtils::makeDisposition(
            $disposition,
            CfdiPdfService::fileName($invoice->counterparty()['rfc'], $invoice->reference(), $extension),
        );
    }

    private function cannotPrint(string $message): RedirectResponse
    {
        return redirect()->route('app.invoices.index')->with('error', $message);
    }
}
