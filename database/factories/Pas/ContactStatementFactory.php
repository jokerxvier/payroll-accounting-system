<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContactStatement>
 */
final class ContactStatementFactory extends Factory
{
    protected $model = ContactStatement::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory()->customer(),
            'type' => 'customer',
            'number' => 'SOA-'.fake()->unique()->numerify('########'),
            'from_date' => CarbonImmutable::today()->startOfMonth(),
            'to_date' => CarbonImmutable::today(),
            'issued_at' => CarbonImmutable::now(),
            'issued_by_user_id' => User::factory()->withoutLmsMirror(),
            'currency' => School::current()->base_currency ?? 'PHP',
            'currency_display' => 'code',
            'source_fingerprint' => hash('sha256', 'fixture'),
            'creation_key' => (string) Str::uuid(),
            'snapshot' => function (array $attributes): array {
                $contact = Contact::query()->findOrFail((int) $attributes['contact_id']);
                $zero = ['unpaid_centavos' => 0, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 0, 'net_centavos' => 0];

                return [
                    'type' => $attributes['type'], 'currency' => $attributes['currency'], 'currency_display' => $attributes['currency_display'],
                    'contact' => ['id' => $contact->id, 'name' => $contact->name, 'code' => $contact->code, 'email' => $contact->email, 'address' => $contact->address, 'tin' => $contact->tin],
                    'organisation' => ['name' => School::current()->name ?? 'School', 'email' => null, 'address' => null, 'tin' => null, 'logo_data_uri' => null],
                    'period' => ['from' => CarbonImmutable::parse($attributes['from_date'])->toDateString(), 'to' => CarbonImmutable::parse($attributes['to_date'])->toDateString()],
                    'opening' => $zero, 'closing' => $zero, 'activity' => [], 'invoices' => [], 'credits' => [], 'advances' => [],
                    'blocking_errors' => [], 'warnings' => [], 'source_fingerprint' => $attributes['source_fingerprint'],
                ];
            },
        ];
    }
}
