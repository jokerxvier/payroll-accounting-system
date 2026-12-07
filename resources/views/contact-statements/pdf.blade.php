@php
    $money = static fn (int $value): string => \App\Support\CurrencyFormatter::format($value, $document['currency'], $document['currency_display']);
    $date = static fn (string $value): string => \Carbon\CarbonImmutable::parse($value)->format('j M Y');
    $organisation = $document['organisation'];
    $contact = $document['contact'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $document['title'] }} {{ $document['number'] }}</title>
    @include('documents.partials.styles')
    <style>
        @page { margin: 30px 28px 38px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #172033; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .header td { vertical-align: top; padding-bottom: 16px; }
        .brand { font-size: 15px; font-weight: bold; margin: 0 0 6px; }
        .logo { width: 58px; max-height: 64px; }
        .title { font-size: 18px; font-weight: bold; text-align: right; }
        .meta { font-size: 9px; font-weight: normal; margin-top: 5px; }
        .contact { margin-bottom: 16px; line-height: 1.5; }
        .label, .muted { color: #526176; font-size: 8px; }
        h2 { font-size: 12px; margin: 16px 0 7px; page-break-after: avoid; }
        th { padding: 7px 5px; background: #e9edf2; text-align: left; font-size: 8px; }
        td { padding: 8px 5px; border-bottom: 1px solid #d8dee8; vertical-align: top; overflow-wrap: break-word; }
        tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        .number { text-align: right; }
        .description { margin-top: 4px; font-size: 8px; color: #526176; }
        .closing { font-weight: bold; background: #f4f6f8; }
        .note { font-size: 8px; color: #526176; line-height: 1.5; margin-top: 8px; padding: 7px 9px; }
        .keep-together { page-break-inside: avoid; }
        .page-footer { position: fixed; bottom: -18px; left: 0; right: 0; font-size: 7px; color: #526176; }
        .page-footer td { padding: 4px 0 0; border: 0; border-top: 1px solid #d8dee8; }
        .page-number:before { content: counter(page); }
    </style>
</head>
<body>
<table class="page-footer"><tr><td>{{ $document['number'] }} · {{ $document['currency'] }}</td><td class="number">Page <span class="page-number"></span></td></tr></table>
<table class="header">
    <tr>
        @if ($organisation['logo_data_uri'] ?? null)<td style="width: 65px; border: 0"><img class="logo" src="{{ $organisation['logo_data_uri'] }}" alt=""></td>@endif
        <td style="border: 0">
            <p class="brand">{{ $organisation['name'] }}</p>
            @if ($organisation['address'] ?? null)<div>{{ $organisation['address'] }}</div>@endif
            @if ($organisation['email'] ?? null)<div>{{ $organisation['email'] }}</div>@endif
            @if ($organisation['tin'] ?? null)<div>Tax ID: {{ $organisation['tin'] }}</div>@endif
        </td>
        <td class="title" style="width: 225px; border: 0">
            {{ $document['title'] }}
            <div class="meta">{{ $document['number'] }}</div>
            <div class="meta">{{ $date($document['from_date']) }} – {{ $date($document['to_date']) }}</div>
            <div class="meta">Issued {{ \Carbon\CarbonImmutable::parse($document['issued_at'])->format('j M Y H:i T') }}</div>
            <div class="meta">Currency: {{ $document['currency'] }}</div>
        </td>
    </tr>
</table>
<div class="contact">
    <div class="label">{{ $document['type'] === 'customer' ? 'Customer' : 'Supplier' }}</div>
    <strong>{{ $contact['name'] }}</strong>
    @if ($contact['code'] ?? null)<div>{{ $contact['code'] }}</div>@endif
    @if ($contact['address'] ?? null)<div>{{ $contact['address'] }}</div>@endif
    @if ($contact['email'] ?? null)<div>{{ $contact['email'] }}</div>@endif
    @if ($contact['tin'] ?? null)<div>Tax ID: {{ $contact['tin'] }}</div>@endif
</div>
<h2>Balance summary</h2>
<table>
    <thead><tr><th>Balance</th><th class="number">Unpaid items</th><th class="number">Unapplied credits</th><th class="number">Advances</th><th class="number">Net balance</th></tr></thead>
    <tbody>
        @foreach (['opening' => 'Opening', 'closing' => 'Closing'] as $key => $label)
            <tr @class(['closing' => $key === 'closing'])><td>{{ $label }}</td><td class="number">{{ $money($document[$key]['unpaid_centavos']) }}</td><td class="number">{{ $money($document[$key]['unapplied_credit_centavos']) }}</td><td class="number">{{ $money($document[$key]['advance_centavos']) }}</td><td class="number">{{ $money($document[$key]['net_centavos']) }}</td></tr>
        @endforeach
    </tbody>
</table>
<p class="note">{{ $document['type'] === 'customer' ? 'A positive net balance is owed by the customer to the organisation.' : 'A positive net balance is owed by the organisation to the supplier.' }} A negative net balance represents available credit or an advance. Unpaid items, unapplied credits and advances are shown separately above.</p>
<h2>Dated activity</h2>
<table>
    <thead><tr><th style="width: 12%">Date</th><th style="width: 34%">Document / activity</th><th class="number">Increase</th><th class="number">Decrease</th><th class="number">Running balance</th></tr></thead>
    <tbody>
        @forelse ($document['activity'] as $row)
            <tr><td>{{ $date($row['date']) }}</td><td>{{ $row['reference'] ?? '' }}<div class="description">{{ ucfirst(str_replace('_', ' ', $row['type'])) }} · {{ $row['description'] }}</div></td><td class="number">{{ $money($row['increase_centavos']) }}</td><td class="number">{{ $money($row['decrease_centavos']) }}</td><td class="number">{{ $money($row['running_balance_centavos']) }}</td></tr>
        @empty
            <tr><td colspan="5">No activity in this period.</td></tr>
        @endforelse
        <tr class="closing"><td colspan="4">Closing balance</td><td class="number">{{ $money($document['closing']['net_centavos']) }}</td></tr>
    </tbody>
</table>
<div @class(['keep-together' => count($document['invoices']) <= 4])>
<h2>{{ $document['type'] === 'customer' ? 'Unpaid invoices' : 'Unpaid bills' }} at the closing date</h2>
<table>
    <thead><tr><th style="width: 30%">Reference / dates</th><th class="number">Original / brought forward</th><th class="number">Paid</th><th class="number">Credited</th><th class="number">Unpaid</th></tr></thead>
    <tbody>
        @forelse ($document['invoices'] as $row)
            <tr><td>{{ $row['number'] ?? '' }}<div class="description">Issued {{ $date($row['issue_date']) }}@if ($row['due_date'])<br>Due {{ $date($row['due_date']) }}@endif @if ($row['is_opening_item'])<br>Opening item @endif</div></td><td class="number">{{ $money($row['original_centavos']) }}</td><td class="number">{{ $money($row['paid_centavos']) }}</td><td class="number">{{ $money($row['credited_centavos']) }}</td><td class="number">{{ $money($row['due_centavos']) }}</td></tr>
        @empty
            <tr><td colspan="5">No unpaid items.</td></tr>
        @endforelse
    </tbody>
</table>
</div>
<div @class(['keep-together' => count($document['credits']) <= 4])>
<h2>Unapplied credits at the closing date</h2>
<table>
    <thead><tr><th style="width: 38%">Reference / issue date</th><th class="number">Credit total</th><th class="number">Applied</th><th class="number">Available</th></tr></thead>
    <tbody>
        @forelse ($document['credits'] as $row)
            <tr><td>{{ $row['number'] ?? '' }}<div class="description">{{ $date($row['issue_date']) }}</div></td><td class="number">{{ $money($row['total_centavos']) }}</td><td class="number">{{ $money($row['applied_centavos']) }}</td><td class="number">{{ $money($row['available_centavos']) }}</td></tr>
        @empty
            <tr><td colspan="4">No unapplied credits.</td></tr>
        @endforelse
    </tbody>
</table>
</div>
<div @class(['keep-together' => count($document['advances']) <= 4])>
<h2>Advances at the closing date</h2>
<table>
    <thead><tr><th>Reference</th><th>Payment date</th><th class="number">Available advance</th></tr></thead>
    <tbody>
        @forelse ($document['advances'] as $row)
            <tr><td>{{ $row['reference'] ?? '' }}</td><td>{{ $date($row['payment_date']) }}</td><td class="number">{{ $money($row['amount_centavos']) }}</td></tr>
        @empty
            <tr><td colspan="3">No advances.</td></tr>
        @endforelse
    </tbody>
</table>
</div>
<p class="note">This saved statement reflects business-dated activity available when issued. A later statement may include later-entered adjustments.</p>
</body>
</html>
