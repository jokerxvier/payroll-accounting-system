<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exports\PayrollTaxReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PayrollTaxReportRequest;
use App\Models\Pas\School;
use App\Services\Payroll\PayrollTaxReport;
use App\Services\SchoolLogo;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PayrollTaxReportController extends Controller
{
    public function __construct(private readonly PayrollTaxReport $reports, private readonly SchoolLogo $logos) {}

    public function index(PayrollTaxReportRequest $request): Response
    {
        $school = School::current();
        abort_unless($school instanceof School, 404);
        $from = CarbonImmutable::parse($request->validated('from'));
        $to = CarbonImmutable::parse($request->validated('to'));
        $report = $this->reports->build($school->id, $school->base_currency, $from, $to);
        $allRows = $report['rows'];
        unset($report['rows']);
        $filters = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $page = max(1, $request->integer('page', 1));

        return Inertia::render('admin/reports/payroll-tax', [
            'filters' => $filters, 'report' => $report,
            'rows' => new LengthAwarePaginator(array_slice($allRows, ($page - 1) * 25, 25), count($allRows), 25, $page, [
                'path' => $request->url(), 'query' => $filters,
            ]),
        ]);
    }

    public function export(PayrollTaxReportRequest $request): BinaryFileResponse|HttpResponse
    {
        $school = School::current();
        abort_unless($school instanceof School, 404);
        $from = CarbonImmutable::parse($request->validated('from'));
        $to = CarbonImmutable::parse($request->validated('to'));
        $report = $this->reports->build($school->id, $school->base_currency, $from, $to);
        $format = $request->validated('format', 'xlsx');
        $filename = sprintf('payroll-tax_%s_%s.%s', $from->toDateString(), $to->toDateString(), $format);
        if ($format === 'pdf') {
            return Pdf::loadView('reports.payroll-tax-pdf', [
                'report' => $report, 'from' => $from, 'to' => $to, 'school' => $school,
                'logo' => $this->logos->dataUri($school), 'generatedAt' => CarbonImmutable::now(),
            ])->setPaper('a4', 'landscape')->download($filename);
        }

        return Excel::download(new PayrollTaxReportExport($report, $school->name, $from, $to), $filename, ExcelWriter::XLSX);
    }
}
