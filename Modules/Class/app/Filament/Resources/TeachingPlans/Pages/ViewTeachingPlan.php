<?php

namespace Modules\Class\Filament\Resources\TeachingPlans\Pages;

use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Modules\Class\Filament\Resources\TeachingPlans\TeachingPlanResource;
use Modules\Class\Services\TeachingPlanOverview;

class ViewTeachingPlan extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TeachingPlanResource::class;

    protected static ?string $breadcrumb = 'نمای طرح';

    public function mount(int|string $record): void
    {
        $this->authorizeAccess();
        $this->record = $this->resolveRecord($record);
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    public function getTitle(): string
    {
        return "نمای طرح درس «{$this->getRecordTitle()}»";
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('class::filament.teaching-plan-overview')
                ->viewData(['overview' => app(TeachingPlanOverview::class)->of($this->getRecord())]),
        ]);
    }

    private function authorizeAccess(): void
    {
        abort_unless(TeachingPlanResource::canAccess(), 403);
    }
}
