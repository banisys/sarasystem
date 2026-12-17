<?php

namespace Modules\Class\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Modules\Class\Enums\Frequency;
use Modules\Class\Enums\Weekday;
use Modules\Class\Models\ClassOnlineRoom;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSchedule;
use Modules\Class\Models\TeachingPlan;
use Modules\Class\Services\SessionPlanner;

class TeachingScheduleActions
{
    public static function add(Classroom $classroom): Action
    {
        return Action::make('addSchedule')
            ->label('برنامه درسی')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->size(Size::Small)
            ->authorize(fn (): bool => SessionPlanner::canManage($classroom))
            ->modalHeading('افزودن برنامه درسی')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('ثبت برنامه درسی')
            ->stickyModalFooter()
            ->fillForm(fn (): array => [
                'is_shared' => false,
                'additional_classroom_ids' => [],
                'frequency' => Frequency::Weekly->value,
                'interval' => 1,
                'weekdays' => [],
                'monthly_by' => 'day',
                'mode' => $classroom->mode->value,
                ...SessionActions::onlineRoomState(),
                'starts_on' => max($classroom->starts_on?->toDateString() ?? today()->toDateString(), today()->toDateString()),
                'ends_on' => $classroom->ends_on?->toDateString(),
            ])
            ->schema(fn (): array => self::fields($classroom, creating: true))
            ->action(fn (array $data, SessionPlanner $planner) => SessionActions::attempt(
                fn () => $planner->saveSchedule(null, $classroom, self::normalize($data)),
                'برنامه ذخیره و جلسه‌ها ساخته شد.',
            ));
    }

    public static function edit(Classroom $classroom): Action
    {
        return Action::make('editSchedule')
            ->label('ویرایش')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize(fn (ClassSchedule $record): bool => SessionPlanner::canManage($classroom)
                && $record->classroom_id === $classroom->getKey() && $record->tenant_id === $classroom->tenant_id)
            ->modalWidth('3xl')
            ->stickyModalFooter()
            ->modalDescription(function (ClassSchedule $record): string {
                $preserved = 'جلسه‌های گذشته و جلسه‌هایی که دستی تغییر کرده‌اند عوض نمی‌شوند.';

                if ($record->shared_group_id === null) {
                    return $preserved;
                }

                $titles = $record->groupSchedules()->with('classroom')->get()->pluck('classroom.title')->sort()->implode('، ');

                return "این ویرایش روی برنامهٔ همهٔ کلاس‌های گروه اعمال می‌شود ({$titles}). ".$preserved;
            })
            ->fillForm(fn (ClassSchedule $record): array => [
                'teacher_ids' => $record->teachers->modelKeys(),
                ...$record->only(['subject_id', 'teaching_plan_id', 'interval', 'month_day', 'month_week', 'location']),
                'frequency' => $record->frequency->value,
                'mode' => ($record->mode ?? $classroom->mode)->value,
                ...SessionActions::onlineRoomState($record->onlineRoom),
                'weekdays' => $record->weekdays,
                'month_weekday' => $record->weekdays[0] ?? null,
                'monthly_by' => $record->month_week !== null ? 'weekday' : 'day',
                'starts_on' => $record->starts_on->toDateString(),
                'ends_on' => $record->ends_on->toDateString(),
                'start_time' => substr((string) $record->start_time, 0, 5),
                'end_time' => substr((string) $record->end_time, 0, 5),
            ])
            ->schema(fn (ClassSchedule $record): array => self::fields($classroom, room: $record->onlineRoom))
            ->action(fn (array $data, ClassSchedule $record, SessionPlanner $planner) => SessionActions::attempt(
                fn () => $planner->saveSchedule($record, $classroom, self::normalize($data)),
                'برنامه ذخیره و جلسه‌ها به‌روز شد.',
            ));
    }

    /**
     * @return list<Section>
     */
    private static function fields(Classroom $classroom, bool $creating = false, ?ClassOnlineRoom $room = null): array
    {
        $is = fn (Frequency ...$frequencies): Closure => fn (Get $get): bool => in_array(self::frequency($get), $frequencies, true);
        $monthlyBy = fn (string $by): Closure => fn (Get $get): bool => self::frequency($get) === Frequency::Monthly && $get('monthly_by') === $by;

        $recurrence = Grid::make(['@lg' => 2])
            ->gridContainer()
            ->schema([
                ToggleButtons::make('frequency')
                    ->label('تکرار')
                    ->options(Frequency::class)
                    ->inline()
                    ->required()
                    ->live(),
                TextInput::make('interval')
                    ->label(fn (Get $get): string => 'هر چند '.(self::frequency($get)?->unit() ?? '').' یک بار')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(52)
                    ->required()
                    ->visible($is(Frequency::Daily, Frequency::Weekly, Frequency::Monthly)),
                CheckboxList::make('weekdays')
                    ->label(fn (Get $get): string => self::frequency($get) === Frequency::Daily ? 'فقط در این روزها' : 'روزهای هفته')
                    ->helperText(fn (Get $get): ?string => self::frequency($get) === Frequency::Daily ? 'خالی یعنی همه‌ی روزها.' : null)
                    ->options(Weekday::class)
                    ->columns(['default' => 2, '@sm' => 4, '@xl' => 7])
                    ->required($is(Frequency::Weekly))
                    ->visible($is(Frequency::Daily, Frequency::Weekly))
                    ->columnSpanFull(),
                Radio::make('monthly_by')
                    ->label('در ماه')
                    ->options(['day' => 'روز مشخصی از ماه', 'weekday' => 'روز مشخصی از هفته'])
                    ->inline()
                    ->live()
                    ->visible($is(Frequency::Monthly))
                    ->columnSpanFull(),
                TextInput::make('month_day')
                    ->label('روز ماه')
                    ->helperText('اگر ماه کوتاه‌تر باشد، روز آخر ماه.')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(31)
                    ->required($monthlyBy('day'))
                    ->visible($monthlyBy('day')),
                Select::make('month_week')
                    ->label('کدام')
                    ->options([1 => 'اولین', 2 => 'دومین', 3 => 'سومین', 4 => 'چهارمین', -1 => 'آخرین'])
                    ->required($monthlyBy('weekday'))
                    ->visible($monthlyBy('weekday')),
                Select::make('month_weekday')
                    ->label('روز هفته')
                    ->options(Weekday::class)
                    ->required($monthlyBy('weekday'))
                    ->visible($monthlyBy('weekday')),
            ]);

        $datesAndTimes = Grid::make(['@xs' => 2, '@xl' => 4])
            ->gridContainer()
            ->schema([
                DatePicker::make('starts_on')
                    ->label(fn (Get $get): string => self::frequency($get) === Frequency::Once ? 'تاریخ' : 'از تاریخ')
                    ->jalali()
                    ->prefixIcon(Heroicon::OutlinedCalendarDays)
                    ->columnSpan(fn (Get $get): array => self::frequency($get) === Frequency::Once ? ['@xs' => 2] : [])
                    ->required(),
                DatePicker::make('ends_on')
                    ->label('تا تاریخ')
                    ->jalali()
                    ->prefixIcon(Heroicon::OutlinedCalendarDays)
                    ->afterOrEqual('starts_on')
                    ->required(fn (Get $get): bool => self::frequency($get) !== Frequency::Once)
                    ->visible(fn (Get $get): bool => self::frequency($get) !== Frequency::Once),
                TimePicker::make('start_time')
                    ->label('ساعت شروع')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('end_time')
                    ->label('ساعت پایان')
                    ->seconds(false)
                    ->after('start_time')
                    ->required(),
            ]);

        $details = Grid::make(['@sm' => 2])
            ->gridContainer()
            ->schema([
                ...($creating ? [
                    Toggle::make('is_shared')
                        ->label('برنامه درسی مشترک')
                        ->live()
                        ->columnSpanFull(),
                    Select::make('additional_classroom_ids')
                        ->label('کلاس‌های دیگر')
                        ->helperText('کلاس فعلی در برنامه هست. جلسه‌ها در تقویم همهٔ کلاس‌های انتخاب‌شده ساخته می‌شوند.')
                        ->placeholder('کلاس‌ها را انتخاب کنید')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Classroom::query()->whereKeyNot($classroom->getKey())->orderBy('title')->get()
                            ->filter(SessionPlanner::canManage(...))->pluck('title', 'id')->all())
                        ->visible(fn (Get $get): bool => (bool) $get('is_shared'))
                        ->required()
                        ->validationMessages(['required' => 'حداقل یک کلاس دیگر انتخاب کنید.'])
                        ->live()
                        ->columnSpanFull(),
                ] : []),
                Select::make('subject_id')
                    ->label('درس')
                    ->options(fn (Get $get, SessionPlanner $planner, ?ClassSchedule $record): array => self::commonOptions(
                        $classroom, $get, $record, fn (Classroom $target): array => $planner->subjectOptions($target, $record?->subject_id),
                    ))
                    ->searchable()
                    ->live(),
                Select::make('teaching_plan_id')
                    ->label('طرح درس')
                    ->helperText('سرفصل‌های آن به ترتیب به جلسه‌ها داده می‌شود.')
                    ->options(fn (Get $get, ?ClassSchedule $record): array => TeachingPlan::options(filled($get('subject_id')) ? (int) $get('subject_id') : null, $record?->teaching_plan_id))
                    ->searchable(),
                Select::make('teacher_ids')
                    ->label('کادر آموزش')
                    ->helperText(fn (Get $get, ?ClassSchedule $record): string => $get('is_shared') || $record?->shared_group_id !== null
                        ? 'مدرس باید در همهٔ کلاس‌های برنامه عضو غیرشرکت‌کننده باشد.'
                        : 'مدرس‌های انتخاب‌شده همهٔ جلسه‌های برنامه را با هم برگزار می‌کنند.')
                    ->multiple()
                    ->searchable()
                    ->placeholder('اعضای کادر آموزش را انتخاب کنید')
                    ->options(fn (Get $get, SessionPlanner $planner, ?ClassSchedule $record): array => self::commonOptions(
                        $classroom, $get, $record, $planner->teacherOptions(...),
                    ))
                    ->columnSpanFull(),
                SessionActions::modeField($classroom->mode)->columnSpan(1),
                SessionActions::locationField(),
                SessionActions::onlineRoomFields($room),
            ]);

        return [
            Section::make('زمان‌بندی')->compact()->schema([$recurrence, $datesAndTimes]),
            Section::make('درس و برگزاری')->compact()->schema([$details]),
        ];
    }

    /**
     * @param  Closure(Classroom): array<int, string>  $options
     * @return array<int, string>
     */
    private static function commonOptions(Classroom $classroom, Get $get, ?ClassSchedule $record, Closure $options): array
    {
        $available = $options($classroom);
        $otherIds = match (true) {
            $record?->shared_group_id !== null => $record->groupSchedules()->pluck('classroom_id')->all(),
            (bool) $get('is_shared') => (array) $get('additional_classroom_ids'),
            default => [],
        };
        if ($otherIds === []) {
            return $available;
        }

        $others = Classroom::query()->whereKey($otherIds)->whereKeyNot($classroom->getKey())->get()->filter(SessionPlanner::canManage(...));
        foreach ($others as $other) {
            $available = array_intersect_key($available, $options($other));
        }

        return $available;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalize(array $data): array
    {
        $frequency = Frequency::from($data['frequency'] instanceof Frequency ? $data['frequency']->value : $data['frequency']);
        $byWeekday = $frequency === Frequency::Monthly && ($data['monthly_by'] ?? 'day') === 'weekday';

        return [
            ...$data,
            'frequency' => $frequency,
            'interval' => $frequency === Frequency::Once ? 1 : ($data['interval'] ?? 1),
            'weekdays' => match (true) {
                $byWeekday => [$data['month_weekday'] instanceof Weekday ? $data['month_weekday']->value : (int) $data['month_weekday']],
                in_array($frequency, [Frequency::Daily, Frequency::Weekly], true) => $data['weekdays'] ?? [],
                default => [],
            },
            'month_day' => $frequency === Frequency::Monthly && ! $byWeekday ? $data['month_day'] : null,
            'month_week' => $byWeekday ? (int) $data['month_week'] : null,
        ];
    }

    private static function frequency(Get $get): ?Frequency
    {
        $value = $get('frequency');

        return $value instanceof Frequency ? $value : Frequency::tryFrom((string) $value);
    }
}
