@php
    $money = static fn (int $amount): string => \App\Support\CurrencyFormatter::format($amount, $report['currency'], 'hidden', trimWholeDecimals: true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Accounting tax report</title>
    @include('reports.partials.pdf-styles')
    <style>
        .school-logo { float: right; max-width: 80px; max-height: 64px; }
        .meta { margin-bottom: 8px; }
        .report-summary { margin: 6px 0 12px; }
        .report-summary td { width: 33%; padding: 6px 12px; }
        .report-summary strong { display: block; font-size: 17px; margin-top: 4px; }
        .tax-notes { font-size: 8px; color: #57534e; }
        .summary-group { page-break-inside: avoid; }
        .summary-group h2 { margin: 8px 0 4px; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    @if ($logoDataUri)<img class="school-logo" src="{{ $logoDataUri }}" alt="School logo">@endif
    <p class="eyebrow">{{ $schoolName }}</p>
    <h1>Accounting tax report</h1>
    <p class="meta">Journal dates: {{ $report['from'] }} &ndash; {{ $report['to'] }} &middot; Currency: {{ $report['currency'] }}</p>
    <p class="meta">Generated {{ $generatedAt->format('d M Y, H:i') }} &middot; {{ $report['totals']['entry_count'] }} posted journal entries</p>
    @foreach (['totals' => 'Selected period', 'ytd_totals' => 'Year to date'] as $key => $label)
        <div class="summary-group">
            <h2>{{ $label }} · {{ $key === 'totals' ? $report['from'] : $report['ytd_from'] }} to {{ $key === 'totals' ? $report['to'] : $report['ytd_to'] }} · {{ $report[$key]['entry_count'] }} posted journal entries</h2>
            <table class="report-summary"><tr>
                <td>Output tax<strong>{{ $money($report[$key]['output_tax_centavos']) }}</strong></td>
                <td>Input tax<strong>{{ $money($report[$key]['input_tax_centavos']) }}</strong></td>
                <td>Net tax movement<strong>{{ $money($report[$key]['net_tax_centavos']) }}</strong></td>
            </tr></table>
        </div>
    @endforeach
    <h2>Selected-period activity</h2>
    <table>
        <thead><tr><th>Date</th><th>Journal / reference</th><th>Activity</th><th>Tax account</th><th>Type</th><th class="amount">Debit</th><th class="amount">Credit</th><th class="amount">Tax movement</th></tr></thead>
        <tbody>
        @forelse ($report['rows'] as $row)
            <tr>
                <td>{{ $row['date'] }}</td>
                <td>{{ $row['entry_number'] }}<br><span class="meta">{{ $row['reference'] ?? '' }}</span></td>
                <td>{{ $row['is_reversal'] ? 'Reversal: ' : '' }}{{ ucfirst(str_replace('_', ' ', $row['source_type'])) }}</td>
                <td>{{ $row['account_code'] }} {{ $row['account_name'] }}</td>
                <td>{{ ucfirst($row['tax_type']) }}</td>
                <td class="amount">{{ $money($row['debit_centavos']) }}</td>
                <td class="amount">{{ $money($row['credit_centavos']) }}</td>
                <td class="amount">{{ $money($row['tax_centavos']) }}</td>
            </tr>
        @empty
            <tr><td colspan="8">No posted tax-account activity in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    @foreach ($report['notes'] as $note)<p class="tax-notes">{{ $note }}</p>@endforeach
</body>
</html>
