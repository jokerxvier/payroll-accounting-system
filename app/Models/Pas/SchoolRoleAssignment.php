<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * An explicit grant or revocation. Disabled rows intentionally remain so a
 * later LMS login cannot restore an administrator role that was revoked here.
 *
 * @property int $school_id
 * @property int $user_id
 * @property string $role
 * @property bool $enabled
 * @property int $assigned_by_user_id
 */
final class SchoolRoleAssignment extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const ROLES = ['super-admin', 'payroll-approver'];

    protected $table = 'pas_school_role_assignments';

    protected $fillable = ['school_id', 'user_id', 'role', 'enabled', 'assigned_by_user_id'];

    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'user_id' => 'integer',
            'enabled' => 'boolean',
            'assigned_by_user_id' => 'integer',
        ];
    }
}
