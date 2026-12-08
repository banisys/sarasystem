<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

use App\Filament\Support\PersonRecordActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Modules\Employee\Filament\Resources\Employees\EmployeeResource;
use Modules\Employee\Models\Employee;

class ViewEmployee extends ViewRecord
{
    public const INFORMATION_TAB_LABEL = 'اطلاعات';

    protected static string $resource = EmployeeResource::class;

    public function getTitle(): string
    {
        /** @var Employee $employee */
        $employee = $this->getRecord();

        return $employee->user?->name ?? 'کارمند';
    }

    protected function getAllRelationManagers(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            ...PersonRecordActions::for(PersonRecordActions::STAFF),
            EditAction::make(),
        ];
    }
}
