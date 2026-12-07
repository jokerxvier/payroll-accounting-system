<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\Contact;
use App\Models\Pas\School;
use App\Repositories\Contracts\ContactStatementRepositoryInterface;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class ContactStatementService
{
    public function __construct(private readonly ContactStatementRepositoryInterface $repository) {}

    /** @return array<string, mixed> */
    public function build(Contact $contact, string $type, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $school = School::current();
        if (! $school instanceof School || $school->id !== $contact->school_id) {
            throw new DomainException('Select the contact organisation before preparing a statement.');
        }
        if (! in_array($type, ['customer', 'supplier'], true) || $from->startOfDay()->greaterThan($to->startOfDay())) {
            throw new DomainException('Choose a valid statement side and date range.');
        }

        return DB::transaction(function () use ($contact, $type, $from, $to): array {
            $sources = $this->repository->lockedSources($contact, $type);
            if (! ($type === 'customer' ? $sources->contact->is_customer : $sources->contact->is_supplier)) {
                throw new DomainException('The contact does not have the selected customer or supplier role.');
            }

            return (new ContactStatementCalculation($sources, $type, $from->toDateString(), $to->toDateString()))->result();
        });
    }
}
