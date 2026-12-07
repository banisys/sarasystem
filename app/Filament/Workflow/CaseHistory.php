<?php

namespace App\Filament\Workflow;

use Filament\Schemas\Components\View;
use Illuminate\Support\Str;

/**
 * A case's history as an infolist entry; used in the cartable and on the
 * subject's own page (ADR 0016) as a timeline.
 */
class CaseHistory
{
    /**
     * @param  string  $path  the actions relation, from the infolist's record
     */
    public static function make(string $path = 'actions'): View
    {
        return View::make('filament.workflow.case-history')
            ->viewData(function (View $component) use ($path): array {
                $record = $component->getRecord();
                $case = Str::endsWith($path, '.actions')
                    ? data_get($record, Str::beforeLast($path, '.actions'))
                    : $record;
                $case?->loadMissing(['actions.user']);
                $entries = collect(data_get($record, $path) ?? []);

                return ['entries' => $entries, 'case' => $case];
            })
            ->columnSpanFull();
    }
}
