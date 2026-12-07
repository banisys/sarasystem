<?php

namespace Modules\Contract\Filament\Resources\ContractTypes\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Contract\Filament\Resources\ContractTypes\ContractTypeResource;

class EditContractType extends EditRecord
{
    protected static string $resource = ContractTypeResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(ContractTypeResource::canAccess(), 403);

        parent::authorizeAccess();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('index');
    }
}
