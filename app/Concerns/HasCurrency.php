<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Services\OrganisationCurrency;
use Illuminate\Database\Eloquent\Model;

/** @mixin Model */
trait HasCurrency
{
    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(function () use ($options): bool {
            app(OrganisationCurrency::class)->prepare($this);

            return parent::save($options);
        });
    }
}
