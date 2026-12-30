{{-- Receipts or payments-out register, rendered by dompdf (Phase 13a). --}}
@php
    use App\Services\Accounting\PaymentRegister;
    use App\Support\CurrencyFormatter;

    /** @var \App\Services\Accounting\PaymentRegisterFilters $filters */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Pas\Payment> $payments */
    $money = static fn (int $centavos): string => CurrencyFormatter::format($centavos, $currency);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $filters->title() }} · {{ $filters->periodLabel() }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
<div class="doc">
    <p class="eyebrow">{{ $schoolName }}</p>
    <h1>{{ $filters->title() }}</h1>
    <div class="meta">
        <div>Period: {{ $filters->periodLabel() }} | Currency: {{ $currency }}</div>
        <div>{{ $filters->filterLabel() }} | Payments: {{ $payments->count() }}</div>
        <div>Generated: {{ $generatedAt->toDayDateTimeString() }}</div>
    </div>

    @if ($payments->isEmpty())
        <p class="empty">No payment matches these filters.</p>
    @else
        <table>
            <thead>
            <tr>
                <th>Date</th>
                <th>Reference</th>
                <th>{{ $filters->isReceipts() ? 'From' : 'To' }}</th>
                <th>Account</th>
                <th>Method</th>
                <th class="amount">Amount</th>
                <th class="amount">Unapplied</th>
                <th style="padding-left: 12px">Status</th>
                <th>Ledger entry</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($payments as $payment)
                <tr>
                    <td style="white-space: nowrap">{{ $payment->payment_date->toDateString() }}</td>
                    <td class="code">{{ PaymentRegister::reference($payment) }}</td>
                    <td>{{ $payment->contact?->name }}</td>
                    <td>{{ $payment->cashAccount?->code }} {{ $payment->cashAccount?->name }}</td>
                    <td>{{ PaymentRegister::methodLabel($payment) }}</td>
                    <td class="amount">{{ $money($payment->amount_centavos) }}</td>
                    <td class="amount">{{ $money($payment->unallocated()->centavos()) }}</td>
                    <td style="padding-left: 12px">{{ ucfirst($payment->status) }}</td>
                    <td class="code">{{ $payment->journalEntry?->entry_number }}</td>
                </tr>
            @endforeach
            {{-- In the body, not a tfoot: dompdf repeats a tfoot on every
                 page, which would print the grand totals as page totals. --}}
            @foreach ($totals as $total)
                <tr>
                    <td colspan="5"><strong>Total {{ $total['status'] }} ({{ $total['count'] }})</strong></td>
                    <td class="amount"><strong>{{ $money($total['amount_centavos']) }}</strong></td>
                    <td class="amount"><strong>{{ $money($total['unapplied_centavos']) }}</strong></td>
                    <td colspan="2"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
</body>
</html>
