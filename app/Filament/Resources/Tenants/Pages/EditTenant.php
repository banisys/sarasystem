<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\Schemas\TenantSocialLinks;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Support\IndependentOfTenant;
use App\Models\Tenant;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditTenant extends EditRecord implements IndependentOfTenant
{
    protected static string $resource = TenantResource::class;

    private bool $madePrimary = false;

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

    /**
     * @param  Tenant  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $makePrimary = Arr::pull($data, 'is_primary', false);

        if (! $makePrimary || $record->is_primary || ! ($data['is_active'] ?? $record->is_active)) {
            return parent::handleRecordUpdate($record, $data);
        }

        DB::transaction(function () use ($record, $data): void {
            parent::handleRecordUpdate($record, $data);
            $record->makePrimary();
        });

        $this->madePrimary = true;

        return $record;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->madePrimary
            ? "«{$this->getRecord()->name}» اصلی شد."
            : parent::getSavedNotificationTitle();
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->madePrimary
            ? TenantResource::getUrl(tenant: $this->getRecord())
            : parent::getRedirectUrl();
    }
}
