<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Pas\Contact;
use App\Services\Accounting\Reports\ContactStatementSources;

interface ContactStatementRepositoryInterface
{
    public function lockedSources(Contact $contact, string $type): ContactStatementSources;
}
