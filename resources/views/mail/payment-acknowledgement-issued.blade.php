<x-mail::message>
@if ($document['logo_url'])
<img src="{{ $document['logo_url'] }}" alt="{{ $document['school_name'] }}" width="72" style="max-height: 72px; object-fit: contain; margin-bottom: 12px;">
@endif

# Payment acknowledgement {{ $document['number'] }}

Hello {{ $document['payer_name'] }},

{{ $document['school_name'] }} acknowledges your recorded payment. The attached document includes the payment details and allocation at issue.

**Amount received:** {{ \App\Support\CurrencyFormatter::format($document['amount_centavos'], $document['currency'], $document['currency_display']) }}

**Currency:** {{ $document['currency'] }}

**Payment date:** {{ \Carbon\CarbonImmutable::parse($document['payment_date'])->format('j F Y') }}

**Acknowledgement issued:** {{ $document['issue_date'] }}

Please keep the attached acknowledgement for your records. It is not an official tax receipt.

Thank you,<br>
{{ $document['school_name'] }}
</x-mail::message>
