<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Pas\Payslip;
use App\Models\Pas\StatutoryContribution;
use App\Repositories\Contracts\PayrollTaxReportRepositoryInterface;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * @phpstan-type TaxTotals array{payslip_count:int,gross_pay_centavos:int,taxable_income_centavos:int,employee_tax_centavos:int,employer_tax_centavos:int,total_tax_centavos:int}
 * @phpstan-type TaxRow array{employee_profile_id:int,lms_staff_id:int,full_name:string,staff_no:string|null,period:TaxTotals,ytd:TaxTotals}
 * @phpstan-type TaxReport array{currency:string,ytd_from:string,ytd_to:string,employee_count:int,totals:TaxTotals,ytd_totals:TaxTotals,rows:list<TaxRow>}
 */
final class PayrollTaxReport
{
    public function __construct(private readonly PayrollTaxReportRepositoryInterface $repository) {}

    /** @return TaxReport */
    public function build(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ytdFrom = $to->startOfYear();
        $sourceFrom = $from->lessThan($ytdFrom) ? $from : $ytdFrom;
        /** @var array<int, TaxRow> $rows */
        $rows = [];
        $totals = $this->zero();
        $ytdTotals = $this->zero();

        foreach ($this->repository->payslips($schoolId, $sourceFrom, $to) as $payslip) {
            if ($payslip->currency !== $currency) {
                throw new LogicException('Payroll tax reports cannot combine different currencies.');
            }
            $date = $payslip->payrollRun?->payPeriod?->end_date;
            if ($date === null) {
                continue;
            }
            $id = $payslip->employee_profile_id;
            $rows[$id] ??= [
                'employee_profile_id' => $id, 'lms_staff_id' => $payslip->lms_staff_id,
                'full_name' => 'Staff #'.$payslip->lms_staff_id, 'staff_no' => null,
                'period' => $this->zero(), 'ytd' => $this->zero(),
            ];
            $amounts = $this->amounts($payslip);
            if ($date->greaterThanOrEqualTo($from)) {
                $rows[$id]['period'] = $this->add($rows[$id]['period'], $amounts);
                $totals = $this->add($totals, $amounts);
            }
            if ($date->greaterThanOrEqualTo($ytdFrom)) {
                $rows[$id]['ytd'] = $this->add($rows[$id]['ytd'], $amounts);
                $ytdTotals = $this->add($ytdTotals, $amounts);
            }
        }

        $staff = $this->repository->staff($schoolId, array_keys($rows));
        foreach ($rows as &$row) {
            $person = $staff->get($row['lms_staff_id']);
            $name = $person?->getAttribute('full_name');
            $staffNo = $person?->getAttribute('staff_no');
            $row['full_name'] = is_string($name) && $name !== '' ? $name : $row['full_name'];
            $row['staff_no'] = is_string($staffNo) || is_int($staffNo) ? (string) $staffNo : null;
        }
        unset($row);
        uasort($rows, fn (array $a, array $b): int => strnatcasecmp($a['full_name'], $b['full_name']) ?: $a['employee_profile_id'] <=> $b['employee_profile_id']);

        return [
            'currency' => $currency, 'ytd_from' => $ytdFrom->toDateString(), 'ytd_to' => $to->toDateString(),
            'employee_count' => count($rows), 'totals' => $totals, 'ytd_totals' => $ytdTotals,
            'rows' => array_values($rows),
        ];
    }

    /** @return TaxTotals */
    private function zero(): array
    {
        return ['payslip_count' => 0, 'gross_pay_centavos' => 0, 'taxable_income_centavos' => 0,
            'employee_tax_centavos' => 0, 'employer_tax_centavos' => 0, 'total_tax_centavos' => 0];
    }

    /** @return TaxTotals */
    private function amounts(Payslip $payslip): array
    {
        $values = $this->zero();
        $values['payslip_count'] = 1;
        $values['gross_pay_centavos'] = $payslip->gross_pay_centavos;
        $values['taxable_income_centavos'] = $payslip->taxable_income_centavos;
        foreach ($payslip->audit_lines as $line) {
            $code = $line['code'] ?? null;
            $bucket = $line['bucket'] ?? null;
            $key = match (true) {
                $code === StatutoryContribution::CODE_BIR.'_EMPLOYEE' && $bucket === PayrollLineItem::BUCKET_EMPLOYEE_DEDUCTION => 'employee_tax_centavos',
                $code === StatutoryContribution::CODE_BIR.'_EMPLOYER' && $bucket === PayrollLineItem::BUCKET_EMPLOYER_CONTRIBUTION => 'employer_tax_centavos',
                default => null,
            };
            if ($key === null) {
                continue;
            }
            $amount = $line['amount'] ?? null;
            if (! is_int($amount)) {
                throw new LogicException('A stored payroll tax amount is invalid.');
            }
            $values[$key] += $amount;
        }
        $values['total_tax_centavos'] = $values['employee_tax_centavos'] + $values['employer_tax_centavos'];

        return $values;
    }

    /** @param TaxTotals $left
     * @param  TaxTotals  $right
     * @return TaxTotals
     */
    private function add(array $left, array $right): array
    {
        foreach ($left as $key => $value) {
            $left[$key] = $value + $right[$key];
        }

        return $left;
    }
}
