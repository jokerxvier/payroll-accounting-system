<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Exports\AccountingTaxReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\AccountingTaxReportRequest;
use App\Models\Pas\School;
use App\Services\Accounting\Reports\AccountingTaxReportService;
use App\Services\SchoolLogo;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AccountingTaxReportController extends Controller
{
    public function __construct(private readonly AccountingTaxReportService $reports, private readonly SchoolLogo $logos) {}

    public function index(AccountingTaxReportRequest $request): Response
    {
        $filters = $request->safe()->only(['from', 'to', 'per_page']);
        $filters['per_page'] = (int) $filters['per_page'];

        return Inertia::render('admin/accounting/reports/tax', [
            'filters' => $filters,
            'report' => $this->reports->report(CarbonImmutable::parse($filters['from']), CarbonImmutable::parse($filters['to']), $filters['per_page']),
        ]);
    }

    public function export(AccountingTaxReportRequest $request): BinaryFileResponse|HttpResponse
    {
        $data = $request->validated();
        $report = $this->reports->report(CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']), null);
        /** @var School $school */
        $school = School::current();
        $logo = $this->logos->dataUri($school);
        $filename = 'accounting-tax_'.$data['from'].'_'.$data['to'].'.'.$data['format'];

        return $data['format'] === 'pdf'
            ? Pdf::loadView('reports.accounting-tax-pdf', ['report' => $report, 'schoolName' => $school->name, 'logoDataUri' => $logo, 'generatedAt' => CarbonImmutable::now()])->setPaper('a4', 'landscape')->download($filename)
            : Excel::download(new AccountingTaxReportExport($report, $school->name, $logo), $filename, ExcelWriter::XLSX);
    }
}
