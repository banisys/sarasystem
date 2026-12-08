<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Modules\Employee\Filament\Resources\Employees\EmployeeResource;
use Modules\Employee\Filament\Resources\Employees\Schemas\EmployeeInfolist;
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

    public function infolist(Schema $schema): Schema
    {
        return EmployeeInfolist::configure($schema, grouped: true);
    }
}
