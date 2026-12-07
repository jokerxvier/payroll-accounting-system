<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface SchoolAccessRepositoryInterface
{
    /** @return Collection<int, User> */
    public function usersForSchool(int $schoolId): Collection;
}
