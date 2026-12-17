<?php

namespace Modules\Class\Filament\Resources\Classrooms\RelationManagers;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Filament\Actions\ExamScheduleActions;
use Modules\Class\Filament\Actions\SessionActions;
use Modules\Class\Filament\Actions\TeachingScheduleActions;
use Modules\Class\Filament\Concerns\ShowsSessionCalendar;
use Modules\Class\Filament\Resources\ClassSessions\Tables\ClassSessionsTable;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\Subject;
use Modules\Class\Services\SessionCalendar;
use Modules\Class\Services\SessionPlanner;

/**
 * The «جلسه‌ها» tab of a class (ADR 0023): its sessions on a day, week,
 * month or year calendar (ADR 0047), with non-instructional sessions added
 * by hand. A session opens its page (ADR 0050). The table below is not
 * shown; the tenant's list is «کلاس‌ها → جلسه‌ها».
 */
class SessionsRelationManager extends RelationManager
{
    use ShowsSessionCalendar;

    protected $listeners = ['teaching-schedules-changed' => '$refresh'];

    protected static string $relationship = 'sessions';

    protected static ?string $title = 'جلسه‌ها';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = 'جلسه';

    protected static ?string $pluralModelLabel = 'جلسه‌ها';

    public string $sessionsSubject = '';

    public string $sessionsMode = '';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) ?? false;
    }

    /**
     * The calendar of the tab (ADR 0047).
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('class::filament.session-calendar-header-actions')
                ->schema([
                    Actions::make([
                        ActionGroup::make([
                            $this->addScheduleAction(),
                            $this->addExamScheduleAction(),
                            $this->addSessionAction(),
                        ])
                            ->label('افزودن')
                            ->icon(Heroicon::OutlinedPlus)
                            ->button(),
                    ]),
                ])
                ->hidden(fn (View $component): bool => $component->getChildSchema()->getComponents() === []),
            $this->sessionCalendarComponent(
                Subject::definedSubjects()
                    ->whereIn('id', $this->classroom()->sessions()->select('subject_id'))
                    ->pluck('title', 'id')
                    ->all(),
                ClassMode::cases(),
                showDatePicker: false,
            ),
        ]);
    }

    public function addSessionAction(): Action
    {
        return Action::make('addSession')
            ->label('جلسه‌ی غیر درسی')
            ->icon(Heroicon::OutlinedUsers)
            ->size(Size::Small)
            ->authorize(fn (): bool => SessionPlanner::canManage($this->classroom()))
            ->modalHeading('افزودن جلسه‌ی غیر درسی')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('ثبت جلسه')
            ->stickyModalFooter()
            ->fillForm(fn (array $arguments): array => [
                'mode' => $this->classroom()->mode->value,
                ...SessionActions::onlineRoomState(),
                'date' => $this->parseDate($arguments['date'] ?? null)?->toDateString(),
            ])
            ->schema([
                Grid::make()
                    ->gridContainer()
                    ->columns(['default' => 2, '@md' => 4])
                    ->schema([
                        ...SessionActions::sharedClassroomFields($this->classroom(), 'جلسهٔ مشترک'),
                        TextInput::make('title')->label('عنوان جلسه')->maxLength(255)->columnSpanFull(),
                        DatePicker::make('date')
                            ->label('تاریخ')
                            ->jalali()
                            ->prefixIcon(Heroicon::OutlinedCalendarDays)
                            ->required()
                            ->columnSpan(2),
                        TimePicker::make('start_time')->label('ساعت شروع')->seconds(false)->required(),
                        TimePicker::make('end_time')->label('ساعت پایان')->seconds(false)->after('start_time')->required(),
                        SessionActions::modeField($this->classroom()->mode)->columnSpan(2),
                        SessionActions::locationField()->columnSpan(2),
                        SessionActions::onlineRoomFields(),
                        Select::make('teacher_ids')
                            ->label('کادر آموزش')
                            ->helperText(fn (Get $get): ?string => $get('is_shared') ? 'اعضایی را انتخاب کنید که در همهٔ کلاس‌های جلسه عضو کادر آموزش هستند.' : null)
                            ->placeholder('اعضای کادر آموزش را انتخاب کنید')
                            ->multiple()
                            ->searchable()
                            ->options(fn (Get $get, SessionPlanner $planner): array => $planner->sharedTeacherOptions(
                                $this->classroom(),
                                $get('is_shared') ? (array) $get('additional_classroom_ids') : [],
                            ))
                            ->columnSpanFull(),
                        Textarea::make('note')->label('توضیحات')->rows(2)->columnSpanFull(),
                    ]),
            ])
            ->action(fn (array $data, SessionPlanner $planner) => SessionActions::attempt(
                fn () => $planner->addSession(
                    $this->classroom(), $data, ($data['is_shared'] ?? false) ? ($data['additional_classroom_ids'] ?? []) : null,
                ),
                'جلسه اضافه شد.',
            ));
    }

    public function addExamScheduleAction(): Action
    {
        return ExamScheduleActions::add($this->classroom());
    }

    public function addScheduleAction(): Action
    {
        return TeachingScheduleActions::add($this->classroom())
            ->after(fn () => $this->dispatch('teaching-schedules-changed')->to(SchedulesRelationManager::class));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => SessionActions::withAttendanceCounts($query->with(['classroom', 'subject', 'teachers', 'substitutes'])))
            ->columns(SessionActions::columns(withClass: false))
            ->filters(ClassSessionsTable::filters(withClass: false))
            ->headerActions([$this->addSessionAction()])
            ->recordActions([SessionActions::recordActions()]);
    }

    protected function calendarData(SessionCalendar $calendar, string $view, CarbonImmutable $date): array
    {
        $subjectId = filter_var($this->sessionsSubject, FILTER_VALIDATE_INT) ?: null;

        return $calendar->forClassroom($this->classroom(), $view, $date, $subjectId, ClassMode::tryFrom($this->sessionsMode));
    }

    private function classroom(): Classroom
    {
        /** @var Classroom */
        return $this->getOwnerRecord();
    }
}
