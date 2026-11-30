<?php

namespace Modules\Class\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Modules\Class\Filament\Resources\ScorePeriods\ScorePeriodResource;
use Modules\Class\Filament\Resources\Terms\TermResource;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Models\Term;
use Modules\Class\Services\TermTimeline;

class TimelineAction
{
    public static function make(bool $withScorePeriods = false): Action
    {
        return Action::make('timeline')
            ->label('نمودار بازه‌ها')
            ->icon(Heroicon::OutlinedChartBar)
            ->color('gray')
            ->modalHeading(fn (): string => match (true) {
                ! $withScorePeriods => 'بازه‌ی ترم‌های آموزشی',
                TermResource::canAccess() => 'بازه‌ی ترم‌های آموزشی و دوره‌های نمره‌دهی',
                default => 'بازه‌ی دوره‌های نمره‌دهی',
            })
            ->modalWidth(Width::SevenExtraLarge)
            ->modalContent(fn (TermTimeline $timeline): View => view('class::filament.term-timeline', [
                'showTermCards' => ! $withScorePeriods,
                'timeline' => $timeline->build(
                    includeTerms: TermResource::canAccess(),
                    includeScorePeriods: $withScorePeriods && ScorePeriodResource::canAccess(),
                ),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('بستن')
            ->visible(fn (): bool => (TermResource::canAccess() && Term::definedTerms()->exists())
                || ($withScorePeriods && ScorePeriodResource::canAccess() && ScorePeriod::definedPeriods()->exists()));
    }
}
