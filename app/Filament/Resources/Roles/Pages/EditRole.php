<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\Pages\Concerns\EditsPermissionsByTenant;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\IndependentOfTenant;
use App\Models\Role;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;
use Override;

class EditRole extends EditRecord implements IndependentOfTenant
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
     * Only the role's attributes; its permissions are saved per tenant (ADR 0202).
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return Arr::only($data, ['name', 'label', 'guard_name', 'grants_admin_panel']);
    }

    protected function afterSave(): void
    {
        /** @var Role $role */
        $role = $this->record;

        $this->savePermissionsByTenant($role);
    }
}
