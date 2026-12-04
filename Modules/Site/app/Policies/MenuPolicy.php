<?php

declare(strict_types=1);

namespace Modules\Site\Policies;

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Site\Models\Menu;

class MenuPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return self::tenantOptions($user, 'ViewAny:Menu') !== [];
    }

    public function view(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'View:Menu');
    }

    public function create(User $user): bool
    {
        return self::tenantOptions($user, 'Create:Menu') !== [];
    }

    public function update(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'Update:Menu');
    }

    public function delete(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'Delete:Menu');
    }

    public function deleteAny(User $user): bool
    {
        return self::tenantOptions($user, 'DeleteAny:Menu') !== [];
    }

    public function restore(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'Restore:Menu');
    }

    public function forceDelete(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'ForceDelete:Menu');
    }

    public function forceDeleteAny(User $user): bool
    {
        return self::tenantOptions($user, 'ForceDeleteAny:Menu') !== [];
    }

    public function restoreAny(User $user): bool
    {
        return self::tenantOptions($user, 'RestoreAny:Menu') !== [];
    }

    public function replicate(User $user, Menu $menu): bool
    {
        return $this->canManageInOwner($user, $menu, 'Replicate:Menu');
    }

    public function reorder(User $user): bool
    {
        return self::tenantOptions($user, 'Reorder:Menu') !== [];
    }

    /** @return array<int, string> */
    public static function tenantOptions(User $user, string $permission): array
    {
        // Listing menus and authorizing their actions reuse the same branch checks.
        $attributes = request()->attributes;
        $key = self::class.':'.$user->getKey().':'.$permission;

        if ($attributes->has($key)) {
            return $attributes->get($key);
        }

        $tenants = $user->getTenants(Filament::getPanel('admin'));

        if (! $user->isSuperAdmin()) {
            try {
                $tenants = $tenants->filter(fn (Tenant $tenant): bool => $tenant->execute(
                    fn (): bool => $user->unsetRelation('roles')->unsetRelation('permissions')->can($permission),
                ));
            } finally {
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }
        }

        $options = $tenants->pluck('name', 'id')->all();
        $attributes->set($key, $options);

        return $options;
    }

    private function canManageInOwner(User $user, Menu $menu, string $permission): bool
    {
        return isset(self::tenantOptions($user, 'ViewAny:Menu')[$menu->tenant_id], self::tenantOptions($user, $permission)[$menu->tenant_id]);
    }
}
