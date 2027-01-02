@php
    $money = static fn (int $value): string => \App\Support\CurrencyFormatter::format($value, $document['currency'], $document['currency_display']);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $document['number'] ?? 'Draft payment receipt' }}</title>
    @include('documents.partials.styles')
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #172033; }
        .header, .facts, .allocations { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; padding-bottom: 18px; }
        .brand-logo { width: 66px; max-height: 66px; margin-right: 14px; }
        .brand { font-size: 16px; font-weight: bold; margin: 0 0 6px; }
        .heading { width: 260px; text-align: right; font-size: 20px; font-weight: bold; }
        .meta { font-size: 10px; font-weight: normal; margin-top: 6px; }
        .facts td { vertical-align: top; width: 50%; padding: 12px 0 20px; }
        .label { color: #526176; font-size: 9px; text-transform: uppercase; margin-bottom: 4px; }
        .received { background: #e9edf2; padding: 16px; margin: 14px 0 20px; }
        .received-amount { font-size: 23px; font-weight: bold; }
        .allocations th { background: #e9edf2; padding: 9px 7px; text-align: left; }
        .allocations td { border-bottom: 1px solid #d8dee8; padding: 11px 7px; vertical-align: top; }
        .allocations .amount { width: 130px; text-align: right; white-space: nowrap; }
        .muted { color: #526176; font-size: 9px; margin-top: 4px; }
        .totals { text-align: right; line-height: 1.8; padding-top: 12px; }
        .watermark { position: fixed; top: 560px; left: 0; right: 0; text-align: center; font-size: 96px; font-weight: bold; color: #dfe4ea; transform: rotate(-32deg); z-index: -1; }
        .footer-note { margin-top: 28px; color: #526176; font-size: 9px; }
    </style>
</head>
<body>
@if ($document['draft'] ?? false)<div class="watermark">DRAFT</div>@endif
<table class="header">
    <tr>
        @if ($logo)<td style="width: 80px"><img class="brand-logo" src="{{ $logo }}" alt=""></td>@endif
        <td>
            <p class="brand">{{ $document['school_name'] }}</p>
            @if ($document['school_address'])<div>{{ $document['school_address'] }}</div>@endif
            @if ($document['school_tin'])<div>{{ $document['tax_id_label'] ?? 'Tax ID' }}: {{ $document['school_tin'] }}</div>@endif
            @if ($document['school_email'])<div>{{ $document['school_email'] }}</div>@endif
        </td>
        <td class="heading">
            Payment receipt
            @if ($document['draft'] ?? false)
                <div class="meta">Draft, not a receipt</div>
            @else
                <div class="meta">{{ $document['number'] }}</div>
                <div class="meta">Issued {{ $document['issue_date'] }}</div>
            @endif
            <div class="meta">Currency: {{ $document['currency'] }}</div>
        </td>
    </tr>
</table>
<table class="facts">
    <tr>
        <td><div class="label">Received from</div><strong>{{ $document['payer_name'] }}</strong>
            @if ($document['payer_address'])<div>{{ $document['payer_address'] }}</div>@endif
            @if ($document['payer_tin'])<div>{{ $document['tax_id_label'] ?? 'Tax ID' }}: {{ $document['payer_tin'] }}</div>@endif
        </td>
        <td>
            <div class="label">Payment details</div>
            <div>Payment date: {{ \Carbon\CarbonImmutable::parse($document['payment_date'])->format('j F Y') }}</div>
            <div>Method: {{ $document['payment_method'] }}</div>
            @if ($document['payment_reference'])<div>Reference: {{ $document['payment_reference'] }}</div>@endif
            @if ($document['journal_entry_number'] ?? null)<div>Ledger entry: {{ $document['journal_entry_number'] }}</div>@endif
        </td>
    </tr>
</table>
<div class="received"><div class="label">Amount received</div><div class="received-amount">{{ $money($document['amount_centavos']) }}</div></div>
<h3>{{ ($document['draft'] ?? false) ? 'Payment allocation' : 'Payment allocation at issue' }}</h3>
@if (count($document['allocations']) > 0)
<table class="allocations">
    <thead><tr><th>Invoice</th><th class="amount">Amount applied</th></tr></thead>
    <tbody>
        @foreach ($document['allocations'] as $allocation)
            <tr>
                <td>{{ $allocation['invoice_number'] ?: 'Unnumbered invoice' }}
                    @if ($allocation['invoice_issue_date'])<div class="muted">Issued {{ \Carbon\CarbonImmutable::parse($allocation['invoice_issue_date'])->format('j F Y') }}</div>@endif
                    @if ($allocation['student_name'])<div class="muted">{{ $allocation['student_name'] }}</div>@endif
                </td>
                <td class="amount">{{ $money($allocation['amount_centavos']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@else
<p>This payment was received as an advance.</p>
@endif
<div class="totals">
    <div>Applied to invoices: <strong>{{ $money($document['allocated_centavos']) }}</strong></div>
    <div>Advance received: <strong>{{ $money($document['unallocated_centavos']) }}</strong></div>
</div>
@if ($document['draft'] ?? false)
<p class="footer-note">Preview of an unposted payment. It confirms nothing until the payment is posted and a receipt is issued.</p>
@else
<p class="footer-note">This receipt confirms the recorded payment and its allocation at issue. It is not an official tax receipt.</p>
@endif
</body>
</html>
