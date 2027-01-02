<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Concerns\ExportsLedgerReports;
use App\Exports\CreditNoteReportExport;
use App\Http\Controllers\Controller;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Services\Accounting\Reports\CreditNoteReport;
use App\Services\Accounting\Reports\CreditNoteReportFilters;
use App\Support\CurrencyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class CreditNoteReportController extends Controller
{
    use ExportsLedgerReports;

    private const PER_PAGE = 25;

    /**
     * dompdf holds the whole table in memory. This keeps a PDF inside PHP's
     * default 128 MB; a longer report goes to Excel.
     */
    private const PDF_ROW_LIMIT = 200;

    public function __construct(private readonly CreditNoteReport $report) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', CreditNote::class);

        $filters = CreditNoteReportFilters::fromRequest($request);

        return Inertia::render('admin/accounting/reports/credit-notes', [
            'rows' => $this->report->rows($filters)
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(fn (CreditNote $note): array => $this->report->row($note)),
            'totals' => $this->report->totals($filters),
            'filters' => $filters->toArray(),
            'currency' => CurrencyFormatter::code(),
            'pdfRowLimit' => self::PDF_ROW_LIMIT,
            // Only customers with a credit note: any other choice is an empty report.
            'customers' => Contact::query()
                ->whereIn('id', CreditNote::query()->select('contact_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /** The report as a file: the page's own filters, every page of it. */
    public function export(Request $request): BinaryFileResponse|HttpResponse
    {
        Gate::authorize('viewAny', CreditNote::class);

        $format = $this->resolveExportFormat($request);
        $filters = CreditNoteReportFilters::fromRequest($request);

        abort_if(
            $format === 'pdf' && $this->report->query($filters)->count() > self::PDF_ROW_LIMIT,
            422,
            sprintf('A PDF holds up to %d credit notes. Narrow the dates, or export to Excel.', self::PDF_ROW_LIMIT),
        );

        ['rows' => $rows, 'totals' => $totals] = $this->report->export($filters);

        $school = CurrencyFormatter::school();
        $schoolName = $school === null ? '' : ($school->registered_name ?: $school->name);
        $currency = CurrencyFormatter::code();

        if ($format === 'pdf') {
            return $this->renderPdf('reports.credit-notes-pdf', [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $totals,
                'schoolName' => $schoolName,
                'currency' => $currency,
            ], $filters->filename($format));
        }

        return Excel::download(
            new CreditNoteReportExport($filters, $rows, $totals, $schoolName, $currency, forCsv: $format === 'csv'),
            $filters->filename($format),
            $this->writerTypeFor($format),
        );
    }
}
