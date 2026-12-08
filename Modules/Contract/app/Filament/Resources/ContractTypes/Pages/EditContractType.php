<?php

namespace Modules\Contract\Filament\Resources\ContractTypes\Pages;

use App\Filament\CustomFields\CustomizeFormAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Contract\Filament\Resources\ContractTypes\ContractTypeResource;
use Modules\Contract\Forms\ContractForm;

class EditContractType extends EditRecord
{
    public const string CUSTOMIZE_FIELDS_ACTION = 'customizeForm';

    protected static string $resource = ContractTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CustomizeFormAction::make(self::CUSTOMIZE_FIELDS_ACTION, new ContractForm, perRecord: true)
                ->label('فیلدهای قرارداد')
                ->record(fn (): Model => $this->getRecord())
                ->authorize('update'),
        ];
    }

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
