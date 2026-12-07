<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\School;
use App\Services\Accounting\ContactStatementDocuments;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use App\Services\Accounting\Reports\ContactStatementService;
use App\Services\OrganisationCurrency;
use App\Services\SchoolLogo;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class SaveContactStatement
{
    public function __construct(
        private readonly ContactStatementService $statements,
        private readonly InternalDocumentNumberAllocator $numbers,
        private readonly ContactStatementDocuments $documents,
        private readonly SchoolLogo $logos,
    ) {}

    public function execute(Contact $contact, string $type, CarbonImmutable $from, CarbonImmutable $to, int $actorUserId, string $previewFingerprint, string $creationKey): ContactStatement
    {
        $tenant = School::current();
        if (! $tenant instanceof School || $tenant->id !== $contact->school_id) {
            throw new DomainException('Select the organisation this contact belongs to.');
        }
        Validator::make(['type' => $type, 'creation_key' => $creationKey, 'preview_fingerprint' => $previewFingerprint], [
            'type' => ['required', 'in:customer,supplier'], 'creation_key' => ['required', 'uuid'], 'preview_fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
        ])->validate();
        if ($from->startOfDay()->greaterThan($to->startOfDay())) {
            throw new DomainException('The statement end date must be on or after its start date.');
        }

        return DB::transaction(function () use ($tenant, $contact, $type, $from, $to, $actorUserId, $previewFingerprint, $creationKey): ContactStatement {
            $school = OrganisationCurrency::lock($tenant->id);
            $contact = Contact::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($contact->id);
            $existing = ContactStatement::query()->where('school_id', $school->id)->where('creation_key', $creationKey)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->contact_id !== $contact->id || $existing->type !== $type || ! $existing->from_date->isSameDay($from)
                    || ! $existing->to_date->isSameDay($to) || $existing->source_fingerprint !== $previewFingerprint
                    || $existing->issued_by_user_id !== $actorUserId) {
                    throw new DomainException('This save request was already used for a different statement. Preview again before saving.');
                }

                return $existing;
            }
            $snapshot = $this->statements->build($contact, $type, $from, $to);
            if ($snapshot['blocking_errors'] !== []) {
                throw new DomainException('This statement cannot be issued until the history issues shown in its preview are resolved.');
            }
            if (! hash_equals($snapshot['source_fingerprint'], $previewFingerprint)) {
                throw new DomainException('The statement changed since your preview. Preview it again before saving.');
            }
            $snapshot['organisation'] = [
                'name' => $school->registered_name ?: $school->name,
                'email' => $school->email, 'address' => $school->business_address,
                'tin' => $school->tin, 'logo_data_uri' => $this->logos->dataUri($school),
            ];
            $now = CarbonImmutable::now();
            $statement = ContactStatement::query()->create([
                'school_id' => $school->id, 'contact_id' => $contact->id, 'type' => $type,
                'number' => $this->numbers->allocate('contact_statement', $now),
                'from_date' => $from->startOfDay(), 'to_date' => $to->startOfDay(),
                'issued_at' => $now, 'issued_by_user_id' => $actorUserId,
                'currency' => $school->base_currency, 'currency_display' => $school->currency_display,
                'source_fingerprint' => $previewFingerprint, 'creation_key' => $creationKey, 'snapshot' => $snapshot,
            ]);
            $this->documents->captureIssued($statement);

            return $statement;
        });
    }
}
