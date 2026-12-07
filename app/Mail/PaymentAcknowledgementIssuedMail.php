<?php

declare(strict_types=1);

namespace App\Mail;

use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class PaymentAcknowledgementIssuedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /** @param array<string, mixed> $document Immutable issued metadata, never live model relations. */
    public function __construct(public readonly array $document, public readonly string $pdfBase64) {}

    public function envelope(): Envelope
    {
        $schoolName = $this->document['school_name'];
        $schoolEmail = $this->document['school_email'];

        return new Envelope(
            from: new Address((string) config('mail.from.address'), $schoolName),
            replyTo: empty($schoolEmail) ? [] : [new Address($schoolEmail, $schoolName)],
            subject: sprintf('Payment acknowledgement %s from %s', $this->document['number'], $schoolName),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.payment-acknowledgement-issued');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $bytes = base64_decode($this->pdfBase64, true);
        if ($bytes === false || $bytes === '') {
            throw new DomainException('The payment acknowledgement attachment is missing or damaged.');
        }

        return [Attachment::fromData(fn (): string => $bytes, $this->document['filename'])->withMime('application/pdf')];
    }
}
