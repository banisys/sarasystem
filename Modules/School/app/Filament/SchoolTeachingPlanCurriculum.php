<?php

namespace Modules\School\Filament;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Modules\Class\Models\Subject;
use Modules\Class\Models\TeachingPlan;
use Modules\Class\Support\TeachingPlanCurriculum;
use Modules\School\Models\Grade;
use Modules\School\Models\Stage;
use Modules\School\Models\TeachingPlanGrade;

class SchoolTeachingPlanCurriculum implements TeachingPlanCurriculum
{
    public function fields(Select $subject): array
    {
        $official = fn (Get $get): bool => (bool) $get('uses_official_curriculum');

        return [
            Toggle::make('uses_official_curriculum')
                ->label('برنامهٔ درسی رسمی')
                ->inline(false)
                ->live()
                ->dehydrated(false)
                ->loadStateFromRelationshipsUsing(fn (Toggle $component, ?TeachingPlan $record) => $component->state($this->assignment($record) !== null))
                ->afterStateUpdated(function (bool $state, Set $set): void {
                    $set('school_stage_id', null);
                    $set('school_grade_id', null);

                    if ($state) {
                        $set('subject_id', null);
                    }
                })
                ->saveRelationshipsUsing(function (TeachingPlan $record, bool $state, Get $get): void {
                    if ($state) {
                        TeachingPlanGrade::query()->updateOrCreate(
                            ['teaching_plan_id' => $record->getKey()],
                            ['grade_id' => (int) $get('school_grade_id')],
                        );

                        return;
                    }

                    TeachingPlanGrade::query()->where('teaching_plan_id', $record->getKey())->delete();
                }),
            Select::make('school_stage_id')
                ->label('دورهٔ تحصیلی')
                ->options(fn (): array => Stage::definedStages()->pluck('title', 'id')->all())
                ->visible($official)
                ->required($official)
                ->live()
                ->dehydrated(false)
                ->loadStateFromRelationshipsUsing(fn (Select $component, ?TeachingPlan $record) => $component->state($this->assignment($record)?->grade->stage_id))
                ->afterStateUpdated(function (Set $set): void {
                    $set('school_grade_id', null);
                    $set('subject_id', null);
                }),
            Select::make('school_grade_id')
                ->label('پایهٔ تحصیلی')
                ->options(fn (Get $get): array => Grade::definedGrades()
                    ->where('school_grades.stage_id', (int) $get('school_stage_id'))
                    ->pluck('school_grades.title', 'school_grades.id')->all())
                ->visible($official)
                ->required($official)
                ->live()
                ->dehydrated(false)
                ->loadStateFromRelationshipsUsing(fn (Select $component, ?TeachingPlan $record) => $component->state($this->assignment($record)?->grade_id))
                ->afterStateUpdated(fn (Set $set) => $set('subject_id', null)),
            $subject
                ->helperText(fn (Get $get): ?string => $official($get) ? null : 'در برنامه‌ی همین درس پیشنهاد می‌شود؛ خالی یعنی برای همه.')
                ->required($official)
                ->options(fn (Get $get, ?TeachingPlan $record): array => $this->subjectOptions($get, $record?->subject_id, $official($get))),
        ];
    }

    /** @return array<int, string> */
    private function subjectOptions(Get $get, ?int $including, bool $official): array
    {
        if (! $official) {
            return Subject::options($including);
        }

        $grade = Grade::definedGrades()
            ->where('school_grades.stage_id', (int) $get('school_stage_id'))
            ->whereKey((int) $get('school_grade_id'))
            ->first();

        if ($grade === null) {
            return [];
        }

        return array_intersect_key(Subject::options($including), array_fill_keys($grade->curricula()->pluck('subject_id')->all(), true));
    }

    private function assignment(?TeachingPlan $record): ?TeachingPlanGrade
    {
        return $record?->getRelationValue('schoolGradeAssignment');
    }
}
