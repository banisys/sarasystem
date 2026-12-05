<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\TenantResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageTenants extends ManageRecords
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...TenantResource::moduleHeaderActions(),
            Action::make('create')
                ->label(__('filament-actions::create.single.label', ['label' => TenantResource::getModelLabel()]))
                ->icon(Heroicon::OutlinedPlus)
                ->authorize(TenantResource::getCreateAuthorizationResponse())
                ->url(fn (): string => $this->getResourceUrl('create')),
        ];
    }
}
