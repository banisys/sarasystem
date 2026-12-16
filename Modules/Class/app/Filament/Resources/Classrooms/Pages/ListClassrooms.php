<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Models\Term;

class ListClassrooms extends ListRecords
{
    protected static string $resource = ClassroomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('ثبت کلاس')
                ->mutateDataUsing(function (array $data): array {
                    $useCustomDates = $data['use_custom_dates'];
                    unset($data['use_custom_dates']);

                    if (! $useCustomDates) {
                        $term = Term::definedTerms()->find($data['term_id']);
                        $data['starts_on'] = $term?->starts_on?->toDateString();
                        $data['ends_on'] = $term?->ends_on?->toDateString();
                    }

                    return $data;
                })
                ->createAnotherAction(fn (Action $action): Action => $action->label('ثبت و بعدی'))
                ->stickyModalFooter(),
        ];
    }
}
