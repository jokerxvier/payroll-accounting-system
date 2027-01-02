<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAllocation;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use App\Services\SchoolLogo;
use DomainException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class PaymentAcknowledgementPdf
{
    private const METHODS = ['cash' => 'Cash', 'cheque' => 'Cheque', 'bank_transfer' => 'Bank transfer', 'online' => 'Online payment', 'other' => 'Other'];

    public function __construct(private readonly DocumentArchiveStore $archives, private readonly SchoolLogo $logos) {}

    public function captureIssued(PaymentAcknowledgement $acknowledgement): void
    {
        if (DB::transactionLevel() === 0 || ! $acknowledgement->wasRecentlyCreated) {
            throw new DomainException('A receipt must be archived in its original creation transaction.');
        }
        [$current, $payment] = $this->lockContext($acknowledgement);
        if (! $payment->isPosted() || ! $payment->isReceipt()) {
            throw new DomainException('Only posted customer payments can have a receipt.');
        }
        $document = $this->issuedMetadata($current);
        $html = view('payment-acknowledgements.pdf', ['document' => $document, 'logo' => $current->snapshot['logo_url'] ?? null])->render();
        $this->archives->capture($current, $html, $document, $current->currency, $current->currency_display);
    }

    public function bytes(PaymentAcknowledgement $acknowledgement): string
    {
        return DB::transaction(function () use ($acknowledgement): string {
            [$current, $payment] = $this->lockContext($acknowledgement);

            return $this->archives->bytes($this->archive($current), $payment->isVoided());
        });
    }

    /** Inline opens in the browser's own viewer, which is where it is previewed and printed. */
    public function download(PaymentAcknowledgement $acknowledgement, bool $inline = false): Response
    {
        return response($this->bytes($acknowledgement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$this->filename($acknowledgement).'"',
        ]);
    }

    /**
     * What the receipt would say if this draft were posted as it stands.
     *
     * Watermarked, unnumbered and never archived: a draft has moved no money,
     * so nothing here may be mistaken for proof that it did.
     */
    public function draftPreview(Payment $payment): Response
    {
        $school = School::current();
        if (! $school instanceof School || $school->id !== $payment->school_id) {
            throw new DomainException('The payment must belong to the current organisation.');
        }
        if (! $payment->isReceipt() || ! $payment->isMutable()) {
            throw new DomainException('Only a draft customer payment has a receipt preview.');
        }
        $payment->loadMissing(['contact', 'allocations.invoice']);
        $allocations = $payment->allocations->map(static fn (PaymentAllocation $allocation): array => [
            'invoice_number' => $allocation->invoice?->number,
            'invoice_issue_date' => $allocation->invoice?->issue_date->toDateString(),
            'student_name' => $allocation->invoice?->student_name,
            'amount_centavos' => $allocation->amount_centavos,
        ])->values()->all();
        $allocated = array_sum(array_column($allocations, 'amount_centavos'));
        $document = [
            'draft' => true, 'number' => null, 'issue_date' => null, 'journal_entry_number' => null,
            'school_name' => $school->registered_name ?: $school->name, 'school_email' => $school->email,
            'school_address' => $school->business_address, 'school_tin' => $school->tin, 'tax_id_label' => $school->tax_id_label,
            'payer_name' => $payment->contact?->name, 'payer_address' => $payment->contact?->address, 'payer_tin' => $payment->contact?->tin,
            'payment_date' => $payment->payment_date->toDateString(),
            'payment_method' => self::METHODS[$payment->method] ?? 'Other',
            'payment_reference' => $payment->reference,
            'amount_centavos' => $payment->amount_centavos,
            'allocated_centavos' => $allocated, 'unallocated_centavos' => $payment->amount_centavos - $allocated,
            'currency' => $payment->currency, 'currency_display' => $school->currency_display,
            'allocations' => $allocations,
        ];
        $html = view('payment-acknowledgements.pdf', ['document' => $document, 'logo' => $this->logos->dataUri($school)])->render();

        return response($this->archives->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="payment-receipt-draft-'.$payment->id.'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    public function metadata(PaymentAcknowledgement $acknowledgement): array
    {
        return DB::transaction(function () use ($acknowledgement): array {
            [$current] = $this->lockContext($acknowledgement);

            return $this->archive($current)->metadata;
        });
    }

    public function filename(PaymentAcknowledgement $acknowledgement): string
    {
        $number = preg_replace('/[^A-Za-z0-9._-]/', '-', $acknowledgement->number);

        return 'payment-receipt-'.$number.'.pdf';
    }

    /** @return array{PaymentAcknowledgement, Payment} */
    private function lockContext(PaymentAcknowledgement $acknowledgement): array
    {
        $school = $this->archives->assertTenant($acknowledgement);
        School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
        $payment = Payment::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($acknowledgement->payment_id);
        $current = PaymentAcknowledgement::query()->where('school_id', $school->id)->where('payment_id', $payment->id)
            ->lockForUpdate()->findOrFail($acknowledgement->id);
        if (! $payment->isReceipt() || (! $payment->isPosted() && ! $payment->isVoided())) {
            throw new DomainException('The payment behind this receipt is not posted or voided.');
        }

        return [$current, $payment];
    }

    private function archive(PaymentAcknowledgement $acknowledgement): DocumentArchive
    {
        return $this->archives->find($acknowledgement)
            ?? throw new DomainException('The original receipt archive is unavailable. It cannot be reconstructed.');
    }

    /** @return array<string, mixed> */
    private function issuedMetadata(PaymentAcknowledgement $acknowledgement): array
    {
        $snapshot = $acknowledgement->snapshot;

        return [
            'number' => $acknowledgement->number,
            'filename' => $this->filename($acknowledgement),
            'issue_date' => $acknowledgement->issue_date->format('j F Y'),
            'school_name' => $snapshot['school_name'], 'school_email' => $snapshot['school_email'] ?? null,
            'school_address' => $snapshot['school_address'] ?? null, 'school_tin' => $snapshot['school_tin'] ?? null,
            'tax_id_label' => $snapshot['tax_id_label'] ?? 'Tax ID',
            'journal_entry_number' => $snapshot['journal_entry_number'] ?? null,
            'logo_url' => $snapshot['logo_original_url'] ?? null,
            'payer_name' => $snapshot['payer_name'], 'payer_address' => $snapshot['payer_address'] ?? null,
            'payer_tin' => $snapshot['payer_tin'] ?? null,
            'payment_date' => $snapshot['payment_date'],
            'payment_method' => self::METHODS[$snapshot['payment_method']] ?? 'Other',
            'payment_reference' => $snapshot['payment_reference'] ?? null,
            'amount_centavos' => $acknowledgement->amount_centavos,
            'allocated_centavos' => $acknowledgement->allocated_centavos,
            'unallocated_centavos' => $acknowledgement->unallocated_centavos,
            'currency' => $acknowledgement->currency, 'currency_display' => $acknowledgement->currency_display,
            'allocations' => array_map(static fn (array $allocation): array => [
                'invoice_number' => $allocation['invoice_number'], 'invoice_issue_date' => $allocation['invoice_issue_date'],
                'student_name' => $allocation['student_name'] ?? null, 'amount_centavos' => $allocation['amount_centavos'],
            ], $snapshot['allocations']),
        ];
    }
}
