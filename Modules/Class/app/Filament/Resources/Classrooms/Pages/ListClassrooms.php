<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;

class ListClassrooms extends ListRecords
{
    protected static string $resource = ClassroomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('ثبت کلاس')
                ->createAnotherAction(fn (Action $action): Action => $action->label('ثبت و بعدی'))
                ->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'classroom-form-modal']),
        ];
    }
}
