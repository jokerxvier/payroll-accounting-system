<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** @property int $id
 * @property int $school_id
 * @property int $series_id
 * @property int $year
 * @property int $next_number
 */
final class InternalNumberCounter extends Model
{
    use Auditable, BelongsToTenant;

    protected $table = 'pas_internal_number_counters';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['school_id' => 'integer', 'series_id' => 'integer', 'year' => 'integer', 'next_number' => 'integer'];
    }
}
