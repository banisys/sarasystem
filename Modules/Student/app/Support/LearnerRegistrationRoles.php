<?php

namespace Modules\Student\Support;

use App\Authorization\DefaultRoles;
use App\Authorization\RoleAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Database\Eloquent\Collection;

class LearnerRegistrationRoles
{
    /**
     * @return Collection<int, Role>
     */
    public static function assignable(User $actor, Tenant $tenant): Collection
    {
        return RoleAssignment::assignableRoles($actor, $tenant)
            ->reject(fn (Role $role): bool => in_array($role->name, [Utils::getPanelUserRoleName(), Role::SUPER_ADMIN], true));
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
