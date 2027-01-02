{{-- Credit note report, rendered by dompdf. --}}
@php
    use App\Services\Accounting\Reports\CreditNoteReportFilters;
    use App\Support\Centavos;

    /** @var CreditNoteReportFilters $filters */
    // No currency on each figure: the heading names it, and eleven columns leave no room.
    $money = static fn (int $centavos): string => Centavos::formatted($centavos);
    $figures = ['net_centavos', 'tax_centavos', 'total_centavos', 'applied_centavos', 'unapplied_centavos'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Credit note report · {{ $filters->periodLabel() }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
<div class="doc">
    <p class="eyebrow">{{ $schoolName }}</p>
    <h1>Credit note report</h1>
    <div class="meta">
        <div>Issue dates: {{ $filters->periodLabel() }} | Currency: {{ $currency }}</div>
        <div>{{ $filters->filterLabel() }} | Credit notes: {{ count($rows) }}</div>
        <div>Applied and unapplied amounts are as of {{ $generatedAt->toDayDateTimeString() }} UTC</div>
    </div>

    @if ($rows === [])
        <p class="empty">No credit note matches these filters.</p>
    @else
        <table>
            <thead>
            <tr>
                <th>Date</th>
                <th>Credit note</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Reason</th>
                <th>Status</th>
                <th class="amount">Net</th>
                <th class="amount">Tax</th>
                <th class="amount">Total</th>
                <th class="amount">Applied</th>
                <th class="amount">Unapplied</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td style="white-space: nowrap">{{ $row['issue_date'] }}</td>
                    <td class="code">{{ $row['number'] }}</td>
                    <td>{{ $row['customer'] }}</td>
                    <td class="code">{{ $row['invoice_number'] }}</td>
                    <td>{{ $row['reason'] }}</td>
                    <td>{{ CreditNoteReportFilters::STATUS_LABELS[$row['status']] ?? $row['status'] }}</td>
                    @foreach ($figures as $figure)
                        <td class="amount">{{ $money($row[$figure]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            {{-- In the body, not a tfoot: dompdf repeats a tfoot on every
                 page, which would print the grand totals as page totals. --}}
            @foreach ($totals as $total)
                <tr>
                    <td colspan="6"><strong>Total {{ strtolower(CreditNoteReportFilters::STATUS_LABELS[$total['status']] ?? $total['status']) }} ({{ $total['count'] }})</strong></td>
                    @foreach ($figures as $figure)
                        <td class="amount"><strong>{{ $money($total[$figure]) }}</strong></td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
</body>
</html>
