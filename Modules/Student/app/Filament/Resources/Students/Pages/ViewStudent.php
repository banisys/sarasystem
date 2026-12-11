<?php

namespace Modules\Student\Filament\Resources\Students\Pages;

use App\Filament\Support\PersonRecordActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;

class ViewStudent extends ViewRecord
{
    protected static string $resource = StudentResource::class;

    public function getTitle(): string
    {
        /** @var Student $student */
        $student = $this->getRecord();

        return $student->user?->name ?? config('madreseyeto.learner_label');
    }

    protected function getAllRelationManagers(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            ...PersonRecordActions::for(PersonRecordActions::LEARNER),
            EditAction::make(),
        ];
    }
}
