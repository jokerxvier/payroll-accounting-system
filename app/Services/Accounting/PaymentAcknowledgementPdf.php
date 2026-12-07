<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use DomainException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class PaymentAcknowledgementPdf
{
    public function __construct(private readonly DocumentArchiveStore $archives) {}

    public function captureIssued(PaymentAcknowledgement $acknowledgement): void
    {
        if (DB::transactionLevel() === 0 || ! $acknowledgement->wasRecentlyCreated) {
            throw new DomainException('An acknowledgement must be archived in its original creation transaction.');
        }
        [$current, $payment] = $this->lockContext($acknowledgement);
        if (! $payment->isPosted() || ! $payment->isReceipt()) {
            throw new DomainException('Only posted customer payments can be acknowledged.');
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

    public function download(PaymentAcknowledgement $acknowledgement): Response
    {
        return response($this->bytes($acknowledgement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($acknowledgement).'"',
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

        return 'payment-acknowledgement-'.$number.'.pdf';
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
            throw new DomainException('The acknowledgement payment is not posted or voided.');
        }

        return [$current, $payment];
    }

    private function archive(PaymentAcknowledgement $acknowledgement): DocumentArchive
    {
        return $this->archives->find($acknowledgement)
            ?? throw new DomainException('The original acknowledgement archive is unavailable. It cannot be reconstructed.');
    }

    /** @return array<string, mixed> */
    private function issuedMetadata(PaymentAcknowledgement $acknowledgement): array
    {
        $snapshot = $acknowledgement->snapshot;
        $methods = ['cash' => 'Cash', 'cheque' => 'Cheque', 'bank_transfer' => 'Bank transfer', 'online' => 'Online payment', 'other' => 'Other'];

        return [
            'number' => $acknowledgement->number,
            'filename' => $this->filename($acknowledgement),
            'issue_date' => $acknowledgement->issue_date->format('j F Y'),
            'school_name' => $snapshot['school_name'], 'school_email' => $snapshot['school_email'] ?? null,
            'school_address' => $snapshot['school_address'] ?? null, 'school_tin' => $snapshot['school_tin'] ?? null,
            'logo_url' => $snapshot['logo_original_url'] ?? null,
            'payer_name' => $snapshot['payer_name'], 'payer_address' => $snapshot['payer_address'] ?? null,
            'payer_tin' => $snapshot['payer_tin'] ?? null,
            'payment_date' => $snapshot['payment_date'],
            'payment_method' => $methods[$snapshot['payment_method']] ?? 'Other',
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
