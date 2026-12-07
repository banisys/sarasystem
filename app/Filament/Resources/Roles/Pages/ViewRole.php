<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\Pages\Concerns\EditsPermissionsByTenant;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\IndependentOfTenant;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRole extends ViewRecord implements IndependentOfTenant
{
    use EditsPermissionsByTenant;

    protected static string $resource = RoleResource::class;

    protected function getActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
