<x-mail::message>
# Statement of account {{ $document['number'] }}

Hello {{ $document['contact']['name'] }},

Please find your saved {{ strtolower($document['title']) }} from {{ $document['organisation']['name'] }} attached as a PDF.

**Statement period:** {{ \Carbon\CarbonImmutable::parse($document['from_date'])->format('j F Y') }} – {{ \Carbon\CarbonImmutable::parse($document['to_date'])->format('j F Y') }}

**{{ $document['type'] === 'customer' ? 'Unpaid invoices' : 'Unpaid bills' }} at period end:** {{ \App\Support\CurrencyFormatter::format($document['closing']['unpaid_centavos'], $document['currency'], $document['currency_display']) }}

**Net position at period end:** {{ \App\Support\CurrencyFormatter::format($document['closing']['net_centavos'], $document['currency'], $document['currency_display']) }}

**Currency:** {{ $document['currency'] }}

The attached statement shows the balances, credits and advances saved when it was issued. Later transactions are not included. Please contact us if you need an updated statement or have a question about these figures.

Thank you,<br>
{{ $document['organisation']['name'] }}
</x-mail::message>
