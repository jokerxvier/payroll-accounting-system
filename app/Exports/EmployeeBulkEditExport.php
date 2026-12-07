<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Lms\Staff;
use App\Models\Pas\EmployeeProfile;
use App\Support\EmployeeSalaryTemplate;
use App\Support\SpreadsheetMoneyFormatter;
use App\ValueObjects\Money;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use Spatie\Multitenancy\Models\Tenant;

/**
 * Bulk-edit template for employee profiles. Produces one row per active
 * employee with the editable payroll-owned fields. The lms_staff_id is
 * the join key — admins must not change it. full_name is included as
 * read-only context so the editor can recognise rows without consulting
 * the LMS.
 *
 * Encrypted fields (TIN / SSS / PhilHealth / Pag-IBIG / bank account
 * number) are intentionally OMITTED from the bulk template — a bulk
 * Excel sheet is the wrong vehicle for distributing decrypted PII at
 * rest. Single-employee edits via the existing edit sheet stay the
 * canonical path for those fields.
 */
final class EmployeeBulkEditExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStrictNullComparison
{
    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'lms_staff_id',
            'full_name (read-only)',
            'employment_classification',
            'pay_frequency',
            'basic_salary',
            'tax_status',
            'date_hired',
            'date_terminated',
            'is_active',
            'template_version',
            'currency',
            'organisation_id',
        ];
    }

    public function collection()
    {
        // Eager-loaded LMS staff names keyed by id, so the template
        // renders with full_name beside each profile without N+1.
        $staffNames = Staff::query()
            ->whereIn('id', EmployeeProfile::query()->pluck('lms_staff_id'))
            ->pluck('full_name', 'id');

        return EmployeeProfile::query()
            ->orderBy('lms_staff_id')
            ->get()
            ->map(fn (EmployeeProfile $p): array => [
                'lms_staff_id' => $p->lms_staff_id,
                'full_name' => $staffNames->get($p->lms_staff_id) ?? '(unknown staff)',
                'employment_classification' => $p->employment_classification,
                'pay_frequency' => $p->pay_frequency,
                'basic_salary' => Money::fromCentavos($p->basic_salary_centavos, $p->currency)->toDecimalString(),
                'tax_status' => $p->tax_status,
                'date_hired' => $p->date_hired?->toDateString(),
                'date_terminated' => $p->date_terminated?->toDateString(),
                'is_active' => $p->is_active ? 1 : 0,
                'template_version' => EmployeeSalaryTemplate::VERSION,
                'currency' => $p->currency,
                'organisation_id' => Tenant::current()?->getKey(),
            ]);
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return ['E' => SpreadsheetMoneyFormatter::DECIMAL_FORMAT];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                if ($sheet->getHighestDataRow() < 2) {
                    return;
                }

                SpreadsheetMoneyFormatter::apply($sheet, 'E2:E'.$sheet->getHighestDataRow());
            },
        ];
    }
}
