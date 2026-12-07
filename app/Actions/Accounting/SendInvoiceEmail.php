<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Actions\Payments\MintInvoicePayToken;
use App\Mail\InvoiceIssuedMail;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Services\Accounting\InvoicePdf;
use App\Support\CurrencyFormatter;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Multitenancy\Models\Tenant;

/**
 * Sends an issued invoice to the person who has to pay it.
 *
 * **Never call this from inside `ApproveInvoice`.** That action wraps the
 * ledger post in a transaction, `QUEUE_CONNECTION` is `sync` in development so
 * a queued mailable runs inline, and `MintInvoicePayToken` opens a nested
 * transaction of its own. A send that failed in there would roll back the
 * approval and its journal entry — an invoice someone approved would silently
 * un-approve — and a token minted in there would die with the rollback. The
 * caller approves first, then sends once the commit has happened.
 *
 * **`sent_at` is claimed before the send, not after.** Horizon retries three
 * times; a handoff that succeeds and then times out on close would otherwise
 * email the family the same invoice two or three times. Same check-then-claim
 * shape as `GatewayWebhookController`.
 *
 * An explicit recipient overrides the payer's address on file. Initial sends
 * also set `onlyIfUnsent`, so a stale page cannot silently request a resend.
 * Deliberate resends may bypass the existing-send guard. Calls without an
 * explicit recipient retain the guard used by unattended approval.
 */
final class SendInvoiceEmail
{
    public function __construct(
        private readonly MintInvoicePayToken $tokens,
        private readonly InvoicePdf $pdf,
    ) {}

    /**
     * @param  ?string  $recipient  Where to send it. Null asks for the payer's
     *                              address on file, which is the unattended
     *                              path; anything else is a person's explicit
     *                              instruction and wins over the stored address.
     * @param  bool  $onlyIfUnsent  Refuse an existing send claim even when a
     *                              recipient was supplied by an initial-send dialog.
     * @return string A sentence for the operator: what happened, or why not.
     *
     * @throws DomainException The document is not in a state that can be sent.
     */
    public function execute(Invoice $invoice, ?string $recipient = null, bool $onlyIfUnsent = false): string
    {
        $tenant = Tenant::current();
        if (! $tenant instanceof School || $invoice->school_id !== $tenant->id) {
            throw new DomainException('The invoice does not belong to the selected organisation.');
        }

        $prepared = DB::transaction(function () use ($invoice, $recipient, $tenant, $onlyIfUnsent): array {
            School::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $current = Invoice::query()->where('school_id', $tenant->id)->lockForUpdate()->find($invoice->id)
                ?? throw new DomainException('The invoice is no longer available.');

            return $this->prepare($current, $recipient, $tenant, $onlyIfUnsent);
        });

        // Financial state and the send claim commit before queue handoff. An
        // outer transaction, if present, must also commit before delivery.
        if ($prepared['mail'] !== null && $prepared['recipient'] !== null) {
            Mail::to($prepared['recipient'])->queue($prepared['mail']->afterCommit());
        }

        return $prepared['message'];
    }

    /** @return array{message: string, recipient: ?string, mail: ?InvoiceIssuedMail} */
    private function prepare(Invoice $invoice, ?string $recipient, School $tenant, bool $onlyIfUnsent): array
    {
        if (! $invoice->isSales() || ! $invoice->isIssued()) {
            throw new DomainException(
                'Only an issued document can be sent. Approve it first.',
            );
        }

        $wasAskedFor = $recipient !== null && $recipient !== '';

        if ($invoice->sent_at !== null && $onlyIfUnsent) {
            throw new DomainException('A send request is already recorded for this invoice. Refresh the page and choose Resend invoice if you want another email.');
        }

        if ($invoice->sent_at !== null && ! $wasAskedFor) {
            return ['message' => sprintf('%s was already sent.', $invoice->number), 'recipient' => null, 'mail' => null];
        }

        $invoice->loadMissing('contact');
        $contact = $invoice->contact;

        if ($contact === null) {
            // The mail is addressed to a person by name, so a missing payer
            // record stops the send even when an address was typed.
            return ['message' => sprintf(
                '%s could not be sent: its payer record is missing.',
                $invoice->number,
            ), 'recipient' => null, 'mail' => null];
        }

        $email = $wasAskedFor ? $recipient : $contact->email;

        if ($email === null || $email === '') {
            // Recorded rather than thrown: a payer with no email address is an
            // ordinary gap in the records, not a failure of the approval that
            // just happened.
            return ['message' => sprintf(
                '%s was approved, but %s has no email address on file, so nothing was sent.',
                $invoice->number,
                $contact->name,
            ), 'recipient' => null, 'mail' => null];
        }

        $token = $this->tokens->execute($invoice);

        // Rendered here, in front of whoever pressed Send, rather than inside
        // the mailable at delivery time. Two reasons, and the second is the
        // one that bites: the attachment is then exactly the document as it
        // stood when the send was ordered, and a template failure is an error
        // the operator sees rather than a queue job that dies quietly having
        // told nobody the invoice never went.
        $pdf = base64_encode($this->pdf->bytes($invoice));
        $original = $this->pdf->metadata($invoice);

        // Claimed before the mail is queued. A crash between the two loses one
        // email, which someone can resend; the other order sends two.
        $invoice->forceFill([
            'sent_at' => now(),
            'sent_to' => $email,
            // Only a document still sitting at `approved` becomes `sent`.
            // Re-sending one that is already partially paid must not walk its
            // status backwards: `sent` reads as "nothing has arrived", and the
            // receivable reports would follow the status rather than the money.
            'status' => $invoice->status === Invoice::STATUS_APPROVED
                ? Invoice::STATUS_SENT
                : $invoice->status,
        ])->save();

        $mail = new InvoiceIssuedMail(
            schoolName: $original['school_name'],
            invoiceNumber: $invoice->number ?? ('Invoice #'.$invoice->getKey()),
            payerName: $original['payer_name'] ?? $contact->name,
            amount: CurrencyFormatter::format($invoice->total_centavos, $original['currency'], $original['currency_display'] === 'hidden' ? 'code' : $original['currency_display']),
            dueDate: $invoice->due_date?->format('j F Y'),
            studentName: $invoice->student_name,
            payUrl: route('public.pay.show', [
                'slug' => $tenant->slug,
                'token' => $token,
            ]),
            // A URL, not an embedded copy: the message stays small, and it
            // resolves the same whether the send runs in-request or on a
            // worker that shares no filesystem with the web node. Needs
            // `storage:link` and a reachable APP_URL, both of which the
            // sidebar logo already depends on.
            logoUrl: $original['logo_url'],
            schoolEmail: $original['school_email'],
            pdfBase64: $pdf,
            pdfFilename: $this->pdf->filename($invoice),
        );

        return ['message' => sprintf('Email requested for %s to %s. Delivery is not yet confirmed.', $invoice->number, $email), 'recipient' => $email, 'mail' => $mail];
    }
}
