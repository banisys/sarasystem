<?php

namespace Modules\Class\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassScoreBook;
use Modules\Class\Models\Classroom;

/**
 * «ثبت نمرات کلاس» on a class: opens its score book page in a new tab (ADR 0234).
 */
class ScoreBookAction
{
    public static function make(): Action
    {
        return Action::make('scoreBook')
            ->label('ثبت نمرات کلاس')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (Classroom $record): bool => ClassScoreBook::canAccess(['record' => $record]))
            ->url(fn (Classroom $record): string => ClassroomResource::getUrl('score-book', ['record' => $record]))
            ->openUrlInNewTab();
    }
}
