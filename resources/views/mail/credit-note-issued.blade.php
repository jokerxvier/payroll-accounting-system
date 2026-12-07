<x-mail::message>
@if ($document['logo_url'])
<img src="{{ $document['logo_url'] }}" alt="{{ $document['school_name'] }}" width="72" style="max-height: 72px; object-fit: contain; margin-bottom: 12px;">
@endif

# Credit note {{ $document['number'] }}

Hello {{ $document['payer_name'] }},

{{ $document['school_name'] }} has issued the attached credit note for invoice **{{ $document['source_invoice_number'] }}**.

**Credit amount:** {{ \App\Support\CurrencyFormatter::format($document['total_centavos'], $document['currency'], $document['currency_display']) }}

**Currency:** {{ $document['currency'] }}

**Issue date:** {{ $document['issue_date'] }}

Please keep the attached document for your records. This credit note is not a payment receipt or confirmation of a refund.

Thank you,<br>
{{ $document['school_name'] }}
</x-mail::message>
