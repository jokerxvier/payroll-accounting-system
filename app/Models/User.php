<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Lms\Staff;
use App\Models\Pas\EmployeeProfile;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Multitenancy\Models\Tenant;
use Spatie\Permission\Traits\HasRoles;

/**
 * Payroll-owned authentication identity. LMS-linked users are identified by
 * (school_id, lms_user_id); payroll ids are independent of LMS ids. Passwords
 * are verified against the school's read-only LMS and mirrored here at login.
 * Payroll-native platform administrators have no LMS identity.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use Notifiable;

    protected $table = 'pas_users';

    protected $guard_name = 'web';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Resolve the employee through the school-scoped LMS identity, never the
     * independently allocated payroll user id. Recheck tenancy before serving
     * the memoized value so a tenant switch cannot expose another school.
     */
    public function getEmployeeProfileAttribute(): ?EmployeeProfile
    {
        $lmsUserId = $this->getAttribute('lms_user_id');
        $schoolId = $this->getAttribute('school_id');
        if ($lmsUserId === null || $schoolId === null || (int) Tenant::current()?->getKey() !== (int) $schoolId) {
            return null;
        }

        if ($this->memoizedEmployeeProfileResolved) {
            return $this->memoizedEmployeeProfile;
        }

        $this->memoizedEmployeeProfileResolved = true;

        $staffId = Staff::query()->where('user_id', $lmsUserId)->value('id');

        if ($staffId === null) {
            return $this->memoizedEmployeeProfile = null;
        }

        return $this->memoizedEmployeeProfile = EmployeeProfile::query()
            ->where('lms_staff_id', $staffId)
            ->first();
    }

    private ?EmployeeProfile $memoizedEmployeeProfile = null;

    private bool $memoizedEmployeeProfileResolved = false;
}
