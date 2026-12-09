<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\Schemas\TenantSocialLinks;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Support\IndependentOfTenant;
use Filament\Resources\Pages\CreateRecord;

class CreateTenant extends CreateRecord implements IndependentOfTenant
{
    protected static string $resource = TenantResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return TenantSocialLinks::prepareForSave($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('index');
    }
}
