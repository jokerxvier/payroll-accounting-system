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

final class ContactStatementIssuedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /** @param array<string, mixed> $document Immutable issued metadata, never live model relations. */
    public function __construct(public readonly array $document, public readonly string $pdfBase64) {}

    public function envelope(): Envelope
    {
        $organisation = $this->document['organisation'];

        return new Envelope(
            from: new Address((string) config('mail.from.address'), $organisation['name']),
            replyTo: empty($organisation['email']) ? [] : [new Address($organisation['email'], $organisation['name'])],
            subject: sprintf('Statement of account %s from %s', $this->document['number'], $organisation['name']),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-statement-issued');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $bytes = base64_decode($this->pdfBase64, true);
        if ($bytes === false || ! str_starts_with($bytes, '%PDF-')) {
            throw new DomainException('The statement attachment is missing or damaged.');
        }

        return [Attachment::fromData(fn (): string => $bytes, $this->document['filename'])->withMime('application/pdf')];
    }
}
