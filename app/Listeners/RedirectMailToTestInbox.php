<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Sends every outgoing email to one test inbox while `mail.always_to` is set.
 *
 * UAT runs on a school's real LMS data, so parents, staff and suppliers have
 * real addresses. Approving a recurring-schedule invoice emails its payer
 * automatically, so a tester could otherwise reach a real family. While
 * `MAIL_ALWAYS_TO` is set, every message goes to that address instead, with no
 * cc/bcc, and `X-Original-Recipients` records who it would have gone to.
 *
 * Production ignores the setting, so a forgotten environment variable can never
 * silence the live system's mail.
 */
final class RedirectMailToTestInbox
{
    public const ORIGINAL_RECIPIENTS_HEADER = 'X-Original-Recipients';

    public function handle(MessageSending $event): void
    {
        $testInbox = config('mail.always_to');

        if (! is_string($testInbox) || trim($testInbox) === '' || app()->isProduction()) {
            return;
        }

        $message = $event->message;
        $originalRecipients = array_map(
            static fn (Address $address): string => $address->toString(),
            [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()],
        );

        $headers = $message->getHeaders();
        $headers->remove('Cc');
        $headers->remove('Bcc');
        $headers->remove(self::ORIGINAL_RECIPIENTS_HEADER);
        $message->to(trim($testInbox));

        if ($originalRecipients !== []) {
            $headers->addTextHeader(self::ORIGINAL_RECIPIENTS_HEADER, implode(', ', $originalRecipients));
        }
    }
}
