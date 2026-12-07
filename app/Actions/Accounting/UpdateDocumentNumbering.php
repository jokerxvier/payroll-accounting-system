<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\InternalNumberCounter;
use App\Models\Pas\School;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Support\Facades\DB;

final class UpdateDocumentNumbering
{
    public function __construct(private readonly InternalDocumentNumberAllocator $numbers) {}

    /** @param array{type:string,prefix:string,padding:int,reset_annually:bool,next_number:int,year:int} $data */
    public function execute(array $data): void
    {
        $school = School::current() ?? throw new DomainException('Select an organisation.');
        DB::transaction(function () use ($school, $data): void {
            OrganisationCurrency::lock($school->id);
            $series = $this->numbers->series($data['type'], $school->id);
            $series->fill(['prefix' => $data['prefix'], 'padding' => $data['padding'], 'reset_annually' => $data['reset_annually']]);
            $year = $series->reset_annually ? $data['year'] : 0;
            $counter = InternalNumberCounter::query()->where('series_id', $series->id)->where('year', $year)->lockForUpdate()->first();
            if ($data['next_number'] < max($counter->next_number ?? 1, $this->numbers->nextUnused($series, $year))) {
                throw new DomainException('The next number cannot reuse an existing or previously reserved number.');
            }
            $series->save();
            if ($counter === null) {
                InternalNumberCounter::create(['school_id' => $school->id, 'series_id' => $series->id, 'year' => $year, 'next_number' => $data['next_number']]);
            } else {
                $counter->update(['next_number' => $data['next_number']]);
            }
        });
    }
}
