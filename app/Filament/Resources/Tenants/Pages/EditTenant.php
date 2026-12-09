<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\Schemas\TenantSocialLinks;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Support\IndependentOfTenant;
use App\Models\Tenant;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord implements IndependentOfTenant
{
    protected static string $resource = TenantResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            ...$this->getRecord()->only(Tenant::LOGO_ATTRIBUTES),
            ...TenantSocialLinks::formData($this->getRecord()->social_links),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return TenantSocialLinks::prepareForSave($data);
    }
}
