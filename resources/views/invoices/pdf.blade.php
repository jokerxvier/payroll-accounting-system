{{-- The printable face of an invoice or a bill.

     Shares its styles with the payslip through
     `documents/partials/styles.blade.php`: same masthead, same filled band for
     the figure the document exists to state.

     One layout for every school. What differs by country is the title and the
     name of the tax number, both set on the organisation page. The amounts run
     subtotal, tax by rate, total; the sales buckets a BIR return is filed from
     sit beside them, because merging exempt and zero-rated into one subtotal
     would lose the distinction for good. A sales document with money owing
     ends in a payment advice the customer can cut off and send back.

     Everything registration-specific renders only when it exists. A school
     prints a clean document rather than empty labels or invented ones —
     those are facts about the client's registration, not defaults the
     software may assume. --}}
@php
    /** Centavos → peso string with thousands separators. */
    $currency = $currency ?? \App\Support\CurrencyFormatter::code();
    $currencyDisplay = $currencyDisplay ?? \App\Support\CurrencyFormatter::display();
    $peso = static fn (int $centavos): string => \App\Support\CurrencyFormatter::format($centavos, $currency, $currencyDisplay);

    /** Trailing zeros off a decimal(12,4) quantity: 2.5000 → 2.5, 1.0000 → 1. */
    $qty = static function (string $quantity): string {
        return str_contains($quantity, '.')
            ? rtrim(rtrim($quantity, '0'), '.')
            : $quantity;
    };

    $isSales = $invoice->isSales();
    $taxMode = $invoice->tax_mode;
    $outsideVat = $taxMode === \App\Models\Pas\Invoice::TAX_MODE_NONE;
    $taxIdLabel = $seller?->tax_id_label ?: 'TIN';

    // A document with no tax on it cannot call itself a tax invoice.
    $title = match (true) {
        ! $isSales => 'Purchase bill',
        $outsideVat && $seller?->invoice_title === 'tax_invoice' => 'Invoice',
        default => \App\Models\Pas\School::INVOICE_TITLES[$seller?->invoice_title] ?? 'Sales invoice',
    };
    $sellerName = $seller?->registered_name ?: $seller?->name;

    $subtotal = $invoice->vatable_sales_centavos
        + $invoice->vat_exempt_sales_centavos
        + $invoice->zero_rated_sales_centavos;

    // Only the buckets carrying something, and none at all on a document
    // outside VAT: its net is parked in the exempt column and is not an
    // exempt sale.
    $buckets = $outsideVat ? [] : array_filter([
        'VATable sales' => $invoice->vatable_sales_centavos,
        'VAT-exempt sales' => $invoice->vat_exempt_sales_centavos,
        'Zero-rated sales' => $invoice->zero_rated_sales_centavos,
    ], static fn (int $centavos): bool => $centavos !== 0);

    // Tax by rate, from the lines. The header figure is the one that posted,
    // so if the lines do not add up to it, print that instead of a breakdown
    // that disagrees with the ledger.
    $taxes = [];
    foreach ($invoice->lines as $line) {
        if ($line->line_tax_centavos !== 0) {
            $label = 'VAT '.($line->taxRate?->ratePercentLabel() ?? '');
            $taxes[$label] = ($taxes[$label] ?? 0) + $line->line_tax_centavos;
        }
    }
    if (array_sum($taxes) !== (int) $invoice->vat_centavos) {
        $taxes = ['VAT' => (int) $invoice->vat_centavos];
    }

    // Optional, so the template can be rendered directly with nothing but an
    // invoice — which the document tests do. `InvoicePdf` always supplies
    // both; `InvoicePdfTest` asserts the link reaches the finished PDF, so
    // these defaults cannot quietly swallow a wiring mistake there.
    $payUrl ??= null;
    $payQr ??= null;

    // Cast rather than compared bare: the column is NOT NULL DEFAULT 0, but
    // the template renders whatever model instance a caller hands it, and a
    // freshly built draft has not been round-tripped through the database yet.
    // `null !== 0` is true, which would have declared an unpaid proforma part
    // paid and then handed null to $peso(), taking the whole render down.
    $paidCentavos = (int) $invoice->amount_paid_centavos;
    $partlyPaid = $paidCentavos !== 0;

    // The figures already carry the code when the school displays it.
    $totalLabel = $currencyDisplay === 'code' ? 'Total' : 'Total '.$currency;
    $owing = $invoice->balanceDue()->centavos();
    $showAdvice = $isSales && ! $invoice->isVoided() && $owing > 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} · {{ $invoice->number ?? 'Draft' }}</title>
    @include('documents.partials.styles')
    <style>
        /* Invoice-only, on top of the shared document styles. */

        /* Every column is given a width. Left to itself dompdf sizes them
           from content and runs the unit price into the VAT rate — "₱2,500.00"
           and "0%" print as "₱2,500.000%". */
        .items { margin-bottom: 10px; }
        .items th {
            font-size: 6.8pt;
            font-weight: normal;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #5B6675;
            text-align: left;
            border-bottom: 1px solid #C8CFD8;
            padding: 0 6px 4px 0;
        }
        .items td {
            font-size: 9pt;
            padding: 4px 6px 4px 0;
            vertical-align: top;
        }
        .items .banded td { background: #EEF1F5; }
        .items .c-desc { width: {{ $outsideVat ? 55 : 46 }}%; }
        .items .c-qty { width: 8%; text-align: right; }
        .items .c-price { width: 19%; text-align: right; }
        .items .c-vat { width: 9%; text-align: right; }
        .items .c-amount { width: 18%; text-align: right; padding-right: 4px; }
        .items td.c-qty,
        .items td.c-price,
        .items td.c-amount { white-space: nowrap; }
        .items .line-account {
            display: block;
            font-size: 7.5pt;
            color: #5B6675;
        }

        .facts { margin-bottom: 14px; }
        .facts .who { width: 34%; padding-right: 14px; }
        .facts .when { width: 39%; padding-right: 14px; }
        .facts .when .id-name { width: 34%; }

        /* Totals under the amount column, sales summary and terms beside. */
        .foot .beside { width: 45%; padding-right: 22px; }
        .foot .figures { width: 55%; }
        .buckets, .settled { margin-bottom: 12px; }
        .buckets td, .settled td { font-size: 8.5pt; padding: 2.5px 0; }
        .buckets .label, .settled .label { color: #5B6675; }
        .buckets .value, .settled .value {
            text-align: right;
            padding-right: 4px;
            white-space: nowrap;
        }
        .settled .balance td {
            border-top: 1px solid #C8CFD8;
            padding-top: 5px;
            font-weight: bold;
            color: #141A24;
        }

        /* The slip a customer cuts off and sends back with the money. The
           dashes are the cutting line, not decoration. */
        .advice { margin-top: 20px; border-top: 1.5px dashed #5B6675; padding-top: 12px; page-break-inside: avoid; }
        .advice-head { font-size: 12pt; font-weight: bold; margin: 0 0 6px; }
        .advice .to { width: 45%; padding-right: 22px; }
        .advice .slip td { font-size: 8.5pt; padding: 3px 0; }
        .advice .slip .label { color: #5B6675; width: 42%; }
        .advice .slip .owed td { font-weight: bold; }
        .advice .slip .enclosed td { padding-top: 12px; border-bottom: 1px solid #141A24; }

        /* A proforma must never be mistaken for an issued document, and a
           voided one must never be mistaken for a live claim. */
        .stamp {
            display: inline-block;
            border: 1.5px solid #1F3A5F;
            color: #1F3A5F;
            padding: 2px 8px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 5px;
        }

        .aside { margin-top: 12px; }

        /* Pay online. Sits with the money rather than in the colophon,
           because it is the next action the total asks for. */
        .pay {
            width: 100%;
            margin-top: 14px;
            border: 1px solid #C8CFD8;
            border-collapse: collapse;
        }
        .pay td { padding: 9px 10px; vertical-align: middle; }
        /* An explicit height with width:auto — dompdf honours max-height
           unreliably, and a QR that scales off its own aspect ratio stops
           scanning. */
        .pay .qr-cell { width: 74px; padding-right: 0; }
        .pay .qr { height: 68px; width: auto; }
        .pay-head {
            font-size: 8.5pt;
            font-weight: bold;
            color: #141A24;
            margin: 0 0 2px;
        }
        .pay-body {
            font-size: 7.5pt;
            color: #5B6675;
            margin: 0 0 6px;
        }
        /* An anchor, which dompdf turns into a clickable annotation — so the
           URL itself never has to appear on the page. On paper the button is
           dead and the QR beside it is the way through, which is the whole
           reason both are here. */
        .pay-btn {
            display: inline-block;
            background: #1F3A5F;
            color: #FFFFFF;
            font-size: 8pt;
            font-weight: bold;
            text-decoration: none;
            padding: 5px 14px;
        }
    </style>
</head>
<body>
@if (!empty($documentNotice))
    <p class="notice">{{ $documentNotice }}</p>
@endif

{{-- ── Masthead ────────────────────────────────────────────────── --}}
<table class="masthead">
    <tr>
        {{-- A data URI, not a URL: dompdf runs with enable_remote off and
             refuses http(s) images silently. --}}
        @if ($logo)
            <td class="seal-cell"><img class="seal" src="{{ $logo }}" alt=""></td>
        @endif
        <td>
            @if ($sellerName)
                <p class="org-name">{{ $sellerName }}</p>
            @endif
            @if ($seller?->tin)
                <p class="org-role">{{ $taxIdLabel }} <span class="mono">{{ $seller->tin }}</span></p>
            @endif
        </td>
        <td class="doctype">
            @if ($invoice->isVoided())
                <div class="stamp">Void</div><br>
            @elseif ($invoice->isDraft())
                <div class="stamp">Draft — not issued</div><br>
            @endif
            {{ $title }}
            <span class="sub mono">{{ $invoice->number ?? '—' }}</span>
        </td>
    </tr>
</table>

<div class="hairline"></div>

{{-- ── Who, what for, when ─────────────────────────────────────── --}}
<table class="facts">
    <tr>
        <td class="who">
            <p class="rail-label">{{ $isSales ? 'Bill to' : 'Received from' }}</p>
            <p class="doc-name">{{ $invoice->contact?->name ?? '—' }}</p>
            @if ($invoice->contact?->address)
                <p class="rail-value rail-muted">{{ $invoice->contact->address }}</p>
            @endif
            @if ($invoice->contact?->tin)
                <p class="rail-value rail-muted">{{ $taxIdLabel }} <span class="mono">{{ $invoice->contact->tin }}</span></p>
            @endif
            {{-- Who the charges are for, when that is not the person paying.
                 A parent settling two children's fees cannot tell the
                 invoices apart without it. --}}
            @if ($invoice->student_name)
                <p class="rail-label" style="margin-top: 9px">Charges for</p>
                <p class="rail-value">{{ $invoice->student_name }}</p>
            @endif
        </td>
        <td class="when">
            <table class="id-table">
                <tr><td class="id-name">{{ $isSales ? 'Invoice date' : 'Bill date' }}</td><td>{{ $invoice->issue_date->format('j F Y') }}</td></tr>
                <tr><td class="id-name">{{ $isSales ? 'Invoice no.' : 'Bill no.' }}</td><td class="mono">{{ $invoice->number ?? '—' }}</td></tr>
                @if ($invoice->reference)
                    <tr><td class="id-name">Reference</td><td class="mono">{{ $invoice->reference }}</td></tr>
                @endif
                @if ($invoice->due_date)
                    <tr><td class="id-name">Due date</td><td><strong>{{ $invoice->due_date->format('j F Y') }}</strong></td></tr>
                @endif
            </table>
            <p class="rail-value rail-muted">Currency: {{ $currency }}</p>
        </td>
        <td>
            @if ($seller?->business_address)
                <p class="rail-label">{{ $isSales ? 'Issued by' : 'Billed to' }}</p>
                @if ($sellerName)
                    <p class="rail-value">{{ $sellerName }}</p>
                @endif
                <p class="rail-value rail-muted">{{ $seller->business_address }}</p>
            @endif
        </td>
    </tr>
</table>

<table class="items">
    <thead>
    <tr>
        <th class="c-desc">Description</th>
        <th class="c-qty">Qty</th>
        <th class="c-price">Unit price</th>
        @unless ($outsideVat)
            <th class="c-vat">Tax</th>
        @endunless
        <th class="c-amount">Amount</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($invoice->lines as $line)
        <tr class="{{ $loop->index % 2 === 1 ? 'banded' : '' }}">
            <td class="c-desc">
                {{ $line->description }}
                @if ($line->account)
                    <span class="line-account">{{ $line->account->name }}</span>
                @endif
            </td>
            <td class="c-qty">{{ $qty((string) $line->quantity) }}</td>
            {{-- Before tax, like the amount beside it, whichever way the
                 price was keyed. --}}
            <td class="c-price">{{ $peso($line->printedUnitPrice($taxMode)->centavos()) }}</td>
            @unless ($outsideVat)
                <td class="c-vat">{{ $line->taxRate?->ratePercentLabel() ?? '—' }}</td>
            @endunless
            <td class="c-amount">{{ $peso($line->line_net_centavos) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="foot">
    <tr>
        <td class="beside">
            @if (! empty($buckets))
                <p class="rail-label">Sales summary</p>
                <table class="buckets">
                    @foreach ($buckets as $label => $centavos)
                        <tr>
                            <td class="label">{{ $label }}</td>
                            <td class="value">{{ $peso($centavos) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if ($invoice->terms)
                <div class="note">
                    <p class="note-head">Terms</p>
                    <p class="note-body">{{ $invoice->terms }}</p>
                </div>
            @endif

            @if ($invoice->isVoided() && $invoice->void_reason)
                <div class="note aside">
                    <p class="note-head">Why this was voided</p>
                    <p class="note-body">{{ $invoice->void_reason }}</p>
                </div>
            @endif
        </td>
        <td class="figures">
            <table class="buckets">
                <tr>
                    <td class="label">Subtotal</td>
                    <td class="value">{{ $peso($subtotal) }}</td>
                </tr>
                @foreach ($taxes as $label => $centavos)
                    @if ($centavos !== 0)
                        <tr>
                            <td class="label">{{ $label }}</td>
                            <td class="value">{{ $peso($centavos) }}</td>
                        </tr>
                    @endif
                @endforeach
            </table>

            <table class="net">
                <tr>
                    <td class="net-label">
                        {{ $totalLabel }}
                        @if ($invoice->due_date)
                            <span class="net-sub">Due {{ $invoice->due_date->format('j F Y') }}</span>
                        @endif
                    </td>
                    <td class="net-amount">{{ $peso($invoice->total_centavos) }}</td>
                </tr>
            </table>

            {{-- Only once something has been received. The balance is the
                 figure that decides whether anyone still has to act, so it
                 carries the weight rather than the amount already settled. --}}
            @if ($partlyPaid)
                <table class="settled">
                    <tr>
                        <td class="label">Paid</td>
                        <td class="value">{{ $peso($paidCentavos) }}</td>
                    </tr>
                    <tr class="balance">
                        <td>Balance due</td>
                        <td class="value">{{ $peso($invoice->balanceDue()->centavos()) }}</td>
                    </tr>
                </table>
            @endif

            {{-- Only for a document that can still take a payment: a sales
                 invoice, issued, with something left owing. The service
                 decides; a null URL means there is nothing to offer. --}}
            @if ($payUrl)
                <table class="pay">
                    <tr>
                        @if ($payQr)
                            <td class="qr-cell">
                                <img class="qr" src="{{ $payQr }}" alt="">
                            </td>
                        @endif
                        <td>
                            <p class="pay-head">Pay online</p>
                            <p class="pay-body">
                                {{ $payQr
                                    ? 'Scan the code, or use the button if you are reading this on screen.'
                                    : 'Use the button below if you are reading this on screen.' }}
                                It opens a page for this invoice only — please do not forward it.
                            </p>
                            <a class="pay-btn" href="{{ $payUrl }}">Pay now</a>
                        </td>
                    </tr>
                </table>
            @endif

        </td>
    </tr>
</table>

@if ($showAdvice)
    <div class="advice">
        <p class="advice-head">Payment advice</p>
        <table>
            <tr>
                <td class="to">
                    <p class="rail-label">To</p>
                    @if ($sellerName)
                        <p class="rail-value">{{ $sellerName }}</p>
                    @endif
                    @if ($seller?->business_address)
                        <p class="rail-value rail-muted">{{ $seller->business_address }}</p>
                    @endif
                </td>
                <td>
                    <table class="slip">
                        <tr><td class="label">Customer</td><td>{{ $invoice->contact?->name ?? '—' }}</td></tr>
                        <tr><td class="label">Invoice no.</td><td class="mono">{{ $invoice->number ?? '—' }}</td></tr>
                        <tr class="owed"><td class="label">Amount due</td><td>{{ $peso($owing) }}</td></tr>
                        <tr><td class="label">Due date</td><td>{{ $invoice->due_date?->format('j F Y') ?? 'On receipt' }}</td></tr>
                        <tr class="enclosed"><td class="label">Amount enclosed</td><td></td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
@endif

{{-- ── Colophon ────────────────────────────────────────────────── --}}
<table class="colophon">
    <tr>
        <td>
            @if ($invoice->isDraft())
                A draft. It reaches the books only when it is approved.
            @elseif ($invoice->isVoided())
                Voided. This document no longer claims payment.
            @else
                Issued {{ $invoice->issue_date->format('j F Y') }}.
            @endif
        </td>
        <td class="right mono">
            {{ $invoice->number ?? ('Draft '.$invoice->getKey()) }}
        </td>
    </tr>
</table>

</body>
</html>
