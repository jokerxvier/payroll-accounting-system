@php
    $money = static fn (int $amount): string => \App\Support\CurrencyFormatter::format($amount, $document['currency'], $document['currency_display']);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $document['number'] }}</title>
    @include('documents.partials.styles')
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #172033; }
        .header, .lines, .facts { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; padding-bottom: 18px; }
        .brand-logo { width: 66px; max-height: 66px; margin-right: 14px; }
        .brand { font-size: 16px; font-weight: bold; margin: 0 0 6px; }
        .heading { text-align: right; font-size: 24px; font-weight: bold; }
        .meta { font-size: 10px; font-weight: normal; margin-top: 6px; }
        .notice { padding: 9px; border: 1px solid #b45309; margin-bottom: 16px; }
        .facts td { vertical-align: top; width: 50%; padding: 12px 0 20px; }
        .label { color: #526176; font-size: 9px; text-transform: uppercase; margin-bottom: 4px; }
        .lines th { background: #e9edf2; padding: 9px 7px; text-align: left; }
        .lines td { border-bottom: 1px solid #d8dee8; padding: 11px 7px; vertical-align: top; }
        .lines .amount { width: 100px; text-align: right; white-space: nowrap; }
        .total { text-align: right; font-size: 15px; font-weight: bold; margin: 20px 0; }
        .reason { padding-top: 12px; }
        .footer-note { margin-top: 28px; color: #526176; font-size: 9px; }
    </style>
</head>
<body>
@if ($note->status === \App\Models\Pas\CreditNote::STATUS_DRAFT)
    <p class="notice"><strong>DRAFT — not issued</strong></p>
@elseif ($note->status === \App\Models\Pas\CreditNote::STATUS_VOIDED)
    <p class="notice"><strong>VOID — this credit note is no longer valid</strong></p>
@endif
@if ($documentNotice)
    <p class="notice">{{ $documentNotice }}</p>
@endif
<table class="header">
    <tr>
        @if ($logo)<td style="width: 80px"><img class="brand-logo" src="{{ $logo }}" alt=""></td>@endif
        <td>
            <p class="brand">{{ $document['school_name'] }}</p>
            @if ($school->business_address)<div>{{ $school->business_address }}</div>@endif
            @if ($school->tin)<div>Tax ID: {{ $school->tin }}</div>@endif
            @if ($document['school_email'])<div>{{ $document['school_email'] }}</div>@endif
        </td>
        <td class="heading">
            Credit note
            <div class="meta">{{ $document['number'] }}</div>
            <div class="meta">{{ $document['issue_date'] }}</div>
            <div class="meta">Currency: {{ $document['currency'] }}</div>
        </td>
    </tr>
</table>
<table class="facts">
    <tr>
        <td><div class="label">Customer</div><strong>{{ $document['payer_name'] }}</strong>
            @if ($note->contact->address)<div>{{ $note->contact->address }}</div>@endif
            @if ($note->contact->tin)<div>Tax ID: {{ $note->contact->tin }}</div>@endif
        </td>
        <td><div class="label">Source invoice</div><strong>{{ $document['source_invoice_number'] }}</strong></td>
    </tr>
</table>
<table class="lines">
    <thead><tr><th>Description</th><th class="amount">Net credit</th><th class="amount">Tax credit</th><th class="amount">Total credit</th></tr></thead>
    <tbody>
        @foreach ($note->lines as $line)
            <tr><td>{{ $line->description }}</td><td class="amount">{{ $money($line->net_centavos) }}</td><td class="amount">{{ $money($line->tax_centavos) }}</td><td class="amount">{{ $money($line->total_centavos) }}</td></tr>
        @endforeach
    </tbody>
</table>
<div class="total">Total credit {{ $money($note->total_centavos) }}</div>
<div class="reason"><div class="label">Reason for credit</div>{{ $note->reason }}</div>
<p class="footer-note">This credit note records a reduction relating to the source invoice. It is not a payment receipt.</p>
</body>
</html>
