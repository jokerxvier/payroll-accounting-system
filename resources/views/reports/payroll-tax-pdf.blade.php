@php
    $money = static fn (int $value): string => \App\Support\CurrencyFormatter::format($value, $report['currency'], 'code', trimWholeDecimals: true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payroll tax report</title>
    @include('reports.partials.pdf-styles')
    <style>
        .logo { max-width: 130px; max-height: 55px; float: right; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        td { overflow-wrap: break-word; }
    </style>
</head>
<body>
<div class="doc">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="School logo">@endif
    <p class="eyebrow">{{ $school->name }}</p>
    <h1>Payroll tax report</h1>
    <div class="meta">
        <div>Currency: {{ $report['currency'] }} · Generated {{ $generatedAt->toDayDateTimeString() }}</div>
        <div>Approved and posted payroll, by pay-period end date. Recorded BIR withholding amounts.</div>
        <div>Employee deductions and school-paid tax are shown separately. Prepared and voided runs are excluded.</div>
    </div>
    @foreach (['period', 'ytd'] as $section)
        @php($totals = $report[$section === 'period' ? 'totals' : 'ytd_totals'])
        <h2>{{ $section === 'period' ? 'Selected period' : 'Year to date' }} · {{ $section === 'period' ? $from->toDateString() : $report['ytd_from'] }} to {{ $section === 'period' ? $to->toDateString() : $report['ytd_to'] }}</h2>
        <table>
            <thead><tr>
                <th>Employee / Staff no.</th><th class="amount">Payslips</th><th class="amount">Gross pay</th>
                <th class="amount">Taxable income</th><th class="amount">Employee tax</th><th class="amount">Employer-paid tax</th><th class="amount">Total tax</th>
            </tr></thead>
            <tbody>
            @forelse ($report['rows'] as $row)
                @php($values = $row[$section])
                <tr><td>{{ $row['full_name'] }}<br><span class="code">{{ $row['staff_no'] ?? $row['lms_staff_id'] }}</span></td>
                    <td class="amount">{{ $values['payslip_count'] }}</td>
                    @foreach (['gross_pay_centavos', 'taxable_income_centavos', 'employee_tax_centavos', 'employer_tax_centavos', 'total_tax_centavos'] as $key)
                        <td class="amount">{{ $money($values[$key]) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No approved or posted payroll in this range or year to date.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><th>Total</th><th class="amount">{{ $totals['payslip_count'] }}</th>
                @foreach (['gross_pay_centavos', 'taxable_income_centavos', 'employee_tax_centavos', 'employer_tax_centavos', 'total_tax_centavos'] as $key)
                    <th class="amount">{{ $money($totals[$key]) }}</th>
                @endforeach
            </tr></tfoot>
        </table>
    @endforeach
    <p class="footnote">Figures use stored payslip amounts. Year-to-date totals run from 1 January of the end-date year through the selected end date.</p>
</div>
</body>
</html>
