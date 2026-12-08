<?php

namespace App\Filament\Resources\WorkflowCases\Schemas;

use App\Filament\Workflow\CaseHistory;
use App\Filament\Workflow\CaseSteps;
use App\Models\WorkflowCase;
use App\Workflow\WorkflowStepExtensions;
use App\Workflow\WorkflowSubjects;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class WorkflowCaseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('پرونده')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('workflow_name')->label('فرایند'),
                        TextEntry::make('status')->label('وضعیت')->badge(),
                        TextEntry::make('current_step')
                            ->label('مرحله‌ی فعلی')
                            ->state(fn (WorkflowCase $record): ?string => $record->currentStep()?->name),
                        TextEntry::make('assignee')
                            ->label('در انتظار')
                            ->state(fn (WorkflowCase $record): ?string => $record->assigneeName())
                            ->placeholder('—'),
                        TextEntry::make('step_started_at')->label('رسیده در')->jalaliDateTime()->placeholder('—'),
                        TextEntry::make('step_due_at')
                            ->label('مهلت انجام')
                            ->jalaliDateTime()
                            ->helperText(fn (WorkflowCase $record): ?string => $record->isStepOverdue() ? 'مهلت این مرحله به پایان رسیده است.' : null)
                            ->visible(fn (WorkflowCase $record): bool => $record->step_due_at !== null),
                        TextEntry::make('claimedBy.name')->label('برداشته‌شده توسط')->placeholder('—'),
                        CaseSteps::make(),
                    ]),
                ...self::details(),
            ])
            ->columns(1);
    }

    /**
     * The subject, the step extensions' sections and the history; shared
     * with «همه‌ی پرونده‌ها».
     *
     * @return list<Section>
     */
    public static function details(): array
    {
        return [
            // The subject's own entries, with the subject as their record.
            Section::make(fn (Section $component): string => WorkflowSubjects::find(self::case($component)->subject_type)?->label() ?? 'اطلاعات')
                ->relationship('subject')
                ->schema(fn (Section $component): array => WorkflowSubjects::find(self::case($component)->subject_type)?->details() ?? [])
                ->columns(1),
            // e.g. the documents of the case (ADR 0019).
            ...collect(WorkflowStepExtensions::all())->flatMap->caseDetails()->all(),
            Section::make('تاریخچه')
                ->collapsible()
                ->schema([CaseHistory::make()]),
        ];
    }

    private static function case(Section $component): WorkflowCase
    {
        /** @var WorkflowCase */
        return $component->getContainer()->getRecord();
    }
}
