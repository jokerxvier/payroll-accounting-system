<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** @property int $id
 * @property int $school_id
 * @property string $type
 * @property string $prefix
 * @property int $padding
 * @property bool $reset_annually
 */
final class InternalNumberSeries extends Model
{
    use Auditable, BelongsToTenant;

    protected $table = 'pas_internal_number_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['school_id' => 'integer', 'padding' => 'integer', 'reset_annually' => 'boolean'];
    }
}
