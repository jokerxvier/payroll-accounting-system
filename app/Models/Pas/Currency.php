<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use Database\Factories\Pas\CurrencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shared currency catalog; deliberately not scoped to the current school.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $symbol
 * @property int $decimal_places
 * @property bool $is_enabled
 * @property-read int|null $schools_count
 */
final class Currency extends Model
{
    use Auditable;

    /** @use HasFactory<CurrencyFactory> */
    use HasFactory;

    protected $table = 'pas_currencies';

    /** @var array<string, mixed> */
    protected $attributes = [
        'decimal_places' => 2,
        'is_enabled' => true,
    ];

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'symbol', 'decimal_places', 'is_enabled'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decimal_places' => 'integer', 'is_enabled' => 'boolean'];
    }

    /** @return HasMany<School, $this> */
    public function schools(): HasMany
    {
        return $this->hasMany(School::class, 'base_currency', 'code');
    }
}
