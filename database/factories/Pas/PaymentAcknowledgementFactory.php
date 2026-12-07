<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentAcknowledgement> */
final class PaymentAcknowledgementFactory extends Factory
{
    protected $model = PaymentAcknowledgement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory()->posted(),
            'number' => 'PA-'.fake()->unique()->numerify('########'),
            'issue_date' => CarbonImmutable::today(),
            'issued_at' => CarbonImmutable::now(),
            'issued_by_user_id' => User::factory()->withoutLmsMirror(),
            'currency_display' => 'code',
            'amount_centavos' => 100_000,
            'allocated_centavos' => 0,
            'unallocated_centavos' => 100_000,
            'snapshot' => ['version' => 1],
        ];
    }

    public function forPayment(Payment $payment): self
    {
        return $this->state(fn (): array => [
            'payment_id' => $payment->id,
            'school_id' => $payment->school_id,
            'currency' => $payment->currency,
            'amount_centavos' => $payment->amount_centavos,
            'allocated_centavos' => $payment->allocated_centavos,
            'unallocated_centavos' => $payment->amount_centavos - $payment->allocated_centavos,
        ]);
    }
}
