<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use stdClass;

interface ContactOverviewRepositoryInterface
{
    public function loadContact(Contact $contact, bool $students): Contact;

    /** @return Collection<string, stdClass> */
    public function invoiceTotals(Contact $contact, string $currency, CarbonImmutable $today): Collection;

    /** @return Collection<string, stdClass> */
    public function paymentTotals(Contact $contact, string $currency): Collection;

    /** @return Collection<string, int> */
    public function creditTotals(Contact $contact, string $currency): Collection;

    /** @return Collection<int, stdClass> */
    public function cashflow(Contact $contact, string $currency, CarbonImmutable $from, CarbonImmutable $to): Collection;

    /** @param array<string, string> $filters
     * @return LengthAwarePaginator<int, Invoice>|LengthAwarePaginator<int, Payment>|LengthAwarePaginator<int, CreditNote>
     */
    public function activity(Contact $contact, array $filters): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, stdClass> */
    public function documents(Contact $contact, string $search): LengthAwarePaginator;

    public function hasCurrencyMismatch(Contact $contact, string $currency): bool;

    /** @return Collection<int, ChartOfAccount> */
    public function accounts(Contact $contact): Collection;
}
