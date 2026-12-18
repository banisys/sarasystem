<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages\Concerns;

use App\Models\Role;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Collection;
use Spatie\Permission\PermissionRegistrar;

/**
 * Saves the permissions ticked in the role form. A role has one set of
 * permissions in every tenant (ADR 0238).
 */
trait SavesRolePermissions
{
    /**
     * Gives the role the ticked permissions. Permissions the form doesn't
     * list stay as they are.
     */
    protected function saveRolePermissions(Role $role): void
    {
        $lists = $this->permissionCheckboxLists();
        $catalog = $lists->flatMap(fn (CheckboxList $field): array => array_keys($field->getOptions()))->unique()->values()->all();
        $ticked = $lists->flatMap(fn (CheckboxList $field): array => array_values(array_intersect(array_keys($field->getOptions()), (array) $field->getState())))->unique();

        $kept = $role->unsetRelation('permissions')->permissions()->whereNotIn('name', $catalog)->get();
        $selected = $ticked->map(fn (string $name) => Utils::getPermissionModel()::firstOrCreate(['name' => $name, 'guard_name' => $role->guard_name]));

        $role->syncPermissions($kept->concat($selected));
        $role->unsetRelation('permissions');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return Collection<int, CheckboxList>
     */
    protected function permissionCheckboxLists(): Collection
    {
        return collect($this->form->getFlatComponents(withActions: false))
            ->filter(fn (mixed $component): bool => $component instanceof CheckboxList && $component->isVisible())
            ->values();
    }
}
