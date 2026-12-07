<?php

namespace Modules\Contract\Filament\Resources\ContractTypes\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Contract\Filament\Resources\ContractTypes\ContractTypeResource;

class CreateContractType extends CreateRecord
{
    protected static string $resource = ContractTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('index');
    }
}
