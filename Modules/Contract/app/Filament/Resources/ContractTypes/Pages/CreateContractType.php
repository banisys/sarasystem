<?php

namespace Modules\Contract\Filament\Resources\ContractTypes\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Modules\Contract\Filament\Resources\ContractTypes\ContractTypeResource;
use Modules\Contract\Models\ContractType;

class CreateContractType extends CreateRecord
{
    private const string CREATE_AND_CUSTOMIZE_ACTION = 'createAndCustomizeFields';

    protected static string $resource = ContractTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make(self::CREATE_AND_CUSTOMIZE_ACTION)
                ->label('فیلدهای قرارداد')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('gray')
                ->authorize(fn (): bool => ContractTypeResource::canAccess() && ContractTypeResource::canEdit(new ContractType))
                ->action(function (): void {
                    try {
                        $this->create();
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->warning()
                            ->title('ابتدا فیلدهای الزامی را تکمیل و خطاهای فرم را برطرف کنید.')
                            ->send();

                        throw $exception;
                    }
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        if ($this->getMountedAction()?->getName() === self::CREATE_AND_CUSTOMIZE_ACTION) {
            return $this->getResourceUrl('edit', [
                'record' => $this->getRecord(),
                'action' => EditContractType::CUSTOMIZE_FIELDS_ACTION,
            ]);
        }

        return $this->getResourceUrl('index');
    }
}
