<?php

namespace Modules\Class\Filament\Resources\ScorePeriods\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Class\Filament\Actions\TimelineAction;
use Modules\Class\Filament\Resources\ScorePeriods\ScorePeriodResource;

class ListScorePeriods extends ListRecords
{
    protected static string $resource = ScorePeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TimelineAction::make(withScorePeriods: true),
            CreateAction::make(),
        ];
    }
}
