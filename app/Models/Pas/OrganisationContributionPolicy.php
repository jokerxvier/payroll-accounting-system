<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only, effective-dated organisation decision. Later decisions
 * supersede earlier ones without altering already computed payroll.
 *
 * @property int $id
 * @property int $school_id
 * @property CarbonImmutable $effective_from
 * @property list<string> $disabled_codes
 * @property list<string> $employer_paid_codes
 * @property string $reason
 */
final class OrganisationContributionPolicy extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $table = 'pas_organisation_contribution_policies';

    protected $fillable = ['school_id', 'effective_from', 'disabled_codes', 'employer_paid_codes', 'reason', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['school_id' => 'integer', 'effective_from' => 'immutable_date', 'disabled_codes' => 'array', 'employer_paid_codes' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new DomainException('Contribution decisions are immutable. Save a new effective-dated decision.'));
        self::deleting(fn () => throw new DomainException('Contribution decisions cannot be deleted.'));
    }
}
