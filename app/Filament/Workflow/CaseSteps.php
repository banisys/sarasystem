<?php

namespace App\Filament\Workflow;

use App\Models\WorkflowCase;
use Filament\Schemas\Components\View;

/**
 * A case's steps as a horizontal progress bar; used on the cartable case
 * page and in «همه‌ی پرونده‌ها» (ADR 0016).
 */
class CaseSteps
{
    public static function make(): View
    {
        return View::make('filament.workflow.case-steps')
            ->viewData(fn (View $component): array => [
                'case' => $component->getRecord() instanceof WorkflowCase ? $component->getRecord() : null,
            ])
            ->columnSpanFull();
    }
}
