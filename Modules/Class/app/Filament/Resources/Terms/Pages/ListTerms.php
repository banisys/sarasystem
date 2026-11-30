<?php

namespace Modules\Class\Filament\Resources\Terms\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Modules\Class\Filament\Resources\Terms\TermResource;
use Modules\Class\Models\Term;
use Modules\Class\Services\TermTimeline;

class ListTerms extends ListRecords
{
    protected static string $resource = TermResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            // The terms' time ranges on one chart (ADR 0170).
            Action::make('timeline')
                ->label('نمودار بازه‌ها')
                ->icon(Heroicon::OutlinedChartBar)
                ->color('gray')
                ->modalHeading('بازه‌ی ترم‌های آموزشی')
                ->modalDescription('هر ترم یک نوار روی محور زمان است؛ ترم جاری با رنگ پررنگ و خط «امروز» مشخص می‌شود.')
                ->modalWidth(Width::SevenExtraLarge)
                ->modalContent(fn (): View => view('class::filament.term-timeline', ['timeline' => app(TermTimeline::class)->build()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('بستن')
                ->visible(fn (): bool => Term::definedTerms()->exists()),
        ];
    }
}
