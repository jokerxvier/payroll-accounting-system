<?php

declare(strict_types=1);

use App\Listeners\RedirectMailToTestInbox;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

beforeEach(function (): void {
    config()->set('mail.default', 'array');

    $this->sendSample = function (): Email {
        Mail::raw('Your invoice is ready.', function (Message $message): void {
            $message->to('parent@example.com', 'A Parent')
                ->cc('guardian@example.com')
                ->bcc('finance@example.com')
                ->subject('Invoice INV-2026-00001');
        });

        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        expect($sent)->toHaveCount(1);

        $email = $sent->first()->getOriginalMessage();
        expect($email)->toBeInstanceOf(Email::class);

        return $email;
    };
});

it('delivers every email to the test inbox when one is set', function (): void {
    config()->set('mail.always_to', 'uat-inbox@example.com');

    $email = ($this->sendSample)();
    $addresses = static fn (array $list): array => array_map(static fn (Address $address): string => $address->getAddress(), $list);

    expect($addresses($email->getTo()))->toBe(['uat-inbox@example.com'])
        ->and($email->getCc())->toBe([])
        ->and($email->getBcc())->toBe([])
        ->and($email->getSubject())->toBe('Invoice INV-2026-00001')
        ->and($email->getHeaders()->get(RedirectMailToTestInbox::ORIGINAL_RECIPIENTS_HEADER)?->getBodyAsString())
        ->toBe('"A Parent" <parent@example.com>, guardian@example.com, finance@example.com');
});

it('leaves recipients alone when no test inbox is set', function (?string $unset): void {
    config()->set('mail.always_to', $unset);

    $email = ($this->sendSample)();

    expect($email->getTo()[0]->getAddress())->toBe('parent@example.com')
        ->and($email->getCc()[0]->getAddress())->toBe('guardian@example.com')
        ->and($email->getBcc()[0]->getAddress())->toBe('finance@example.com')
        ->and($email->getHeaders()->has(RedirectMailToTestInbox::ORIGINAL_RECIPIENTS_HEADER))->toBeFalse();
})->with(['null' => [null], 'empty' => [''], 'blank' => ['   ']]);

it('ignores the test inbox in production so live mail is never silenced', function (): void {
    config()->set('mail.always_to', 'uat-inbox@example.com');
    app()['env'] = 'production';

    $email = ($this->sendSample)();

    expect($email->getTo()[0]->getAddress())->toBe('parent@example.com')
        ->and($email->getCc()[0]->getAddress())->toBe('guardian@example.com')
        ->and($email->getHeaders()->has(RedirectMailToTestInbox::ORIGINAL_RECIPIENTS_HEADER))->toBeFalse();
});
