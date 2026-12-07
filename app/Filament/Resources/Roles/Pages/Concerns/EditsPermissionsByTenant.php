<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages\Concerns;

use App\Models\Role;
use App\Models\Tenant;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Spatie\Permission\PermissionRegistrar;

/**
 * The role form shows one tenant's permissions at a time (ADR 0202). The
 * tenant tabs set $permissionTenant; the selections of the tabs already
 * opened are kept in $tenantPermissions until the role is saved.
 */
trait EditsPermissionsByTenant
{
    /** The tenant whose permissions the form shows; kept in the URL so a reload reopens its tab. */
    #[Url(as: 'branch')]
    public ?string $permissionTenant = null;

    /** @var array<int|string, list<string>> tenant id => selected permission names, for the tabs opened */
    #[Locked]
    public array $tenantPermissions = [];

    /**
     * Tenants that get tabs: the active ones, the primary first.
     *
     * @return Collection<int, string> tenant id => name
     */
    public static function permissionTenants(): Collection
    {
        return once(fn (): Collection => Tenant::query()->active()->orderByDesc('is_primary')->orderBy('name')->pluck('name', 'id'));
    }

    public function activePermissionTenant(): string
    {
        $tenants = static::permissionTenants();

        if ($this->permissionTenant === null || ! $tenants->has((int) $this->permissionTenant)) {
            $current = Filament::getTenant()?->getKey();
            $this->permissionTenant = (string) ($tenants->has($current) ? $current : $tenants->keys()->first());
        }

        return $this->permissionTenant;
    }

    /**
     * The permission names selected for the tenant: its tab's changes, or
     * what the role has there.
     *
     * @return list<string>
     */
    public function permissionNamesFor(string $tenantId): array
    {
        if (array_key_exists($tenantId, $this->tenantPermissions)) {
            return $this->tenantPermissions[$tenantId];
        }

        $record = $this->record;

        if (! $record instanceof Role || ! $record->exists) {
            return [];
        }

        return once(fn (): array => $record->permissionNamesByTenant())[(int) $tenantId] ?? [];
    }

    public function updatingPermissionTenant(): void
    {
        $this->rememberShownPermissions();
    }

    public function updatedPermissionTenant(): void
    {
        $this->showPermissions($this->permissionNamesFor($this->activePermissionTenant()));
    }

    /**
     * Replaces the open tab's selections with another tenant's permissions.
     * They are saved with the form.
     */
    public function copyPermissionsFrom(string $sourceTenantId): void
    {
        if (! static::permissionTenants()->has((int) $sourceTenantId) || $sourceTenantId === $this->activePermissionTenant()) {
            return;
        }

        $this->rememberShownPermissions();
        $this->showPermissions($this->permissionNamesFor($sourceTenantId));
        $this->rememberShownPermissions();
    }

    /**
     * Ticks the given permissions in the checkboxes of the open tab.
     *
     * @param  list<string>  $names
     */
    protected function showPermissions(array $names): void
    {
        $allSelected = true;

        foreach ($this->permissionCheckboxLists() as $field) {
            $options = array_keys($field->getOptions());
            $selected = array_values(array_intersect($options, $names));
            $field->state($selected);
            $allSelected = $allSelected && count($selected) === count($options);
        }

        $this->data['select_all'] = $allSelected;
    }

    /**
     * Keeps the selections of the tab shown, so another tab can be opened.
     */
    protected function rememberShownPermissions(): void
    {
        if ($this->permissionTenant === null || ! static::permissionTenants()->has((int) $this->permissionTenant)) {
            return;
        }

        $this->tenantPermissions[$this->permissionTenant] = $this->permissionCheckboxLists()
            ->flatMap(fn (CheckboxList $field): array => array_values(array_intersect(array_keys($field->getOptions()), (array) $field->getState())))
            ->unique()->sort()->values()->all();
    }

    /**
     * Gives the role the selected permissions in each tenant whose tab was
     * opened. Permissions the form doesn't list stay as they are.
     */
    protected function savePermissionsByTenant(Role $role): void
    {
        $this->rememberShownPermissions();

        $catalog = $this->permissionCheckboxLists()
            ->flatMap(fn (CheckboxList $field): array => array_keys($field->getOptions()))
            ->unique()->values()->all();
        $guard = $role->guard_name;
        $previousTeam = getPermissionsTeamId();

        try {
            foreach ($this->tenantPermissions as $tenantId => $names) {
                if (! static::permissionTenants()->has((int) $tenantId)) {
                    continue;
                }

                setPermissionsTeamId((int) $tenantId);

                $kept = $role->unsetRelation('permissions')->permissions()->whereNotIn('name', $catalog)->get();
                $selected = collect(array_intersect($names, $catalog))
                    ->map(fn (string $name) => Utils::getPermissionModel()::firstOrCreate(['name' => $name, 'guard_name' => $guard]));

                $role->syncPermissions($kept->concat($selected));
            }
        } finally {
            setPermissionsTeamId($previousTeam);
            $role->unsetRelation('permissions');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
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
