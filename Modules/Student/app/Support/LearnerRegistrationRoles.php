<?php

namespace Modules\Student\Support;

use App\Authorization\DefaultRoles;
use App\Authorization\RoleAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class LearnerRegistrationRoles
{
    /**
     * @return Collection<int, Role>
     */
    public static function assignable(User $actor, Tenant $tenant): Collection
    {
        // Learners never get a role that lets them into the admin panel (ADR 0237).
        return RoleAssignment::assignableRoles($actor, $tenant)
            ->reject(fn (Role $role): bool => $role->allowsAdminPanel());
    }

    /**
     * @param  Collection<int, Role>  $assignable
     * @return list<int>
     */
    public static function defaultIds(Collection $assignable): array
    {
        return $assignable->whereNull('tenant_id')->where('name', DefaultRoles::LEARNER)->modelKeys();
    }
}
