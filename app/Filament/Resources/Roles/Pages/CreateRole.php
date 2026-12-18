<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\Pages\Concerns\EditsPermissionsByTenant;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\IndependentOfTenant;
use App\Models\Role;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Override;

class CreateRole extends CreateRecord implements IndependentOfTenant
{
    use EditsPermissionsByTenant;

    protected static string $resource = RoleResource::class;

    /**
     * Shares the floating save bar of the permission editors (theme.css).
     *
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'fi-permission-editor-page'];
    }

    /**
     * Roles are global; their permissions are saved per tenant (ADR 0202).
     */
    #[Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...Arr::only($data, ['name', 'label', 'guard_name', 'grants_admin_panel']), config('permission.column_names.team_foreign_key') => null];
    }

    protected function afterCreate(): void
    {
        /** @var Role $role */
        $role = $this->record;

        $this->savePermissionsByTenant($role);
    }
}
