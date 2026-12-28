<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Actions\Accounting\CreatePaymentAcknowledgement;
use App\Actions\Accounting\SendPaymentAcknowledgementEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\SendPaymentAcknowledgementRequest;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use App\Services\Accounting\PaymentAcknowledgementPdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class PaymentAcknowledgementController extends Controller
{
    public function store(Request $request, Payment $payment, CreatePaymentAcknowledgement $action): RedirectResponse
    {
        Gate::authorize('create', [PaymentAcknowledgement::class, $payment]);
        try {
            $action->execute($payment, (int) $request->user()?->id);
        } catch (DomainException $error) {
            return back()->withErrors(['acknowledgement' => $error->getMessage()]);
        }

        return back()->with('success', 'Payment receipt is ready.');
    }

    public function pdf(Request $request, Payment $payment, PaymentAcknowledgementPdf $pdf): Response|RedirectResponse
    {
        $acknowledgement = $this->forPayment($payment);
        Gate::authorize('download', $acknowledgement);
        try {
            return $pdf->download($acknowledgement, $request->boolean('inline'));
        } catch (DomainException $error) {
            return redirect()->route('admin.payments.show', $payment)->with('error', $error->getMessage());
        }
    }

    public function preview(Payment $payment, PaymentAcknowledgementPdf $pdf): Response
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->isReceipt() && $payment->isMutable(), 404);

        return $pdf->draftPreview($payment);
    }

    public function send(SendPaymentAcknowledgementRequest $request, Payment $payment, SendPaymentAcknowledgementEmail $action): RedirectResponse
    {
        $acknowledgement = $this->forPayment($payment);
        Gate::authorize('send', $acknowledgement);
        try {
            $delivery = $action->execute($acknowledgement, $request->string('email')->toString(), (int) $request->user()?->id, $request->string('idempotency_key')->toString());
        } catch (DomainException $error) {
            return back()->withErrors(['acknowledgement' => $error->getMessage()]);
        }
        if (in_array($delivery->status, [PaymentAcknowledgementDelivery::STATUS_FAILED, PaymentAcknowledgementDelivery::STATUS_CANCELLED], true)) {
            return back()->withErrors(['acknowledgement' => $delivery->last_error ?? 'The receipt could not be sent.']);
        }

        return back()->with('success', $delivery->status === PaymentAcknowledgementDelivery::STATUS_SENT ? 'Payment receipt already sent for this request.' : 'Payment receipt email queued.');
    }

    private function forPayment(Payment $payment): PaymentAcknowledgement
    {
        return PaymentAcknowledgement::query()->where('school_id', $payment->school_id)->where('payment_id', $payment->id)->firstOrFail();
    }
}
