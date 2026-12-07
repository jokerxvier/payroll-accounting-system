<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use App\Services\Accounting\PaymentAcknowledgementPdf;
use App\Services\Accounting\PaymentAcknowledgementSnapshot;
use App\Services\OrganisationCurrency;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreatePaymentAcknowledgement
{
    public function __construct(
        private readonly InternalDocumentNumberAllocator $numbers,
        private readonly PaymentAcknowledgementSnapshot $snapshots,
        private readonly PaymentAcknowledgementPdf $pdf,
    ) {}

    public function execute(Payment $payment, int $actorUserId): PaymentAcknowledgement
    {
        $tenant = School::current();
        if (! $tenant instanceof School || $tenant->id !== $payment->school_id) {
            throw new DomainException('The payment must belong to the current organisation.');
        }

        return DB::transaction(function () use ($payment, $actorUserId): PaymentAcknowledgement {
            $school = OrganisationCurrency::lock($payment->school_id);
            $payment = Payment::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($payment->id);
            $existing = PaymentAcknowledgement::query()->where('school_id', $school->id)
                ->where('payment_id', $payment->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $snapshot = $this->snapshots->capture($payment, $school);
            $now = CarbonImmutable::now();
            $acknowledgement = PaymentAcknowledgement::create([
                'school_id' => $school->id,
                'payment_id' => $payment->id,
                'number' => $this->numbers->allocate('payment_acknowledgement', $now),
                'issue_date' => $now->startOfDay(),
                'issued_at' => $now,
                'issued_by_user_id' => $actorUserId,
                'currency' => $payment->currency,
                'currency_display' => $school->currency_display,
                'amount_centavos' => $payment->amount_centavos,
                'allocated_centavos' => $payment->allocated_centavos,
                'unallocated_centavos' => $payment->amount_centavos - $payment->allocated_centavos,
                'snapshot' => $snapshot,
            ]);
            $this->pdf->captureIssued($acknowledgement);

            return $acknowledgement;
        });
    }
}
