<?php

namespace Modules\Class\Filament\Actions;

use App\Support\EmployeeDirectory;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\Subject;
use Modules\Class\Services\SessionPlanner;

class ExamScheduleActions
{
    public static function add(Classroom $classroom): Action
    {
        return Action::make('addExamSchedule')
            ->label('جلسه آزمون')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->size(Size::Small)
            ->authorize(fn (): bool => SessionPlanner::canManage($classroom))
            ->modalHeading('افزودن جلسه آزمون')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('ثبت جلسهٔ آزمون')
            ->stickyModalFooter()
            ->schema([self::form($classroom)])
            ->action(function (array $data, SessionPlanner $planner) use ($classroom): void {
                abort_unless(SessionPlanner::canManage($classroom), 403);

                $otherClasses = ($data['is_shared'] ?? false) ? ($data['additional_classroom_ids'] ?? []) : null;
                SessionActions::attempt(
                    fn () => $planner->addExamSessions($classroom, [$data], $otherClasses),
                    'جلسهٔ آزمون ثبت شد.',
                );
            });
    }

    public static function edit(): Action
    {
        return Action::make('editExamSchedule')
            ->label('ویرایش')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize(fn (ClassSession $record): bool => SessionPlanner::canManage($record->classroom))
            ->visible(fn (ClassSession $record): bool => $record->status !== SessionStatus::Cancelled)
            ->modalHeading('ویرایش جلسه آزمون')
            ->modalWidth('3xl')
            ->modalDescription(fn (ClassSession $record): string => $record->status === SessionStatus::Scheduled && $record->starts_at->isFuture()
                ? 'تغییر زمان جلسه را در تقویم کلاس می‌بینید. زمان آزمون آنلاینِ متصل، تنظیم جداگانه‌ای دارد.'
                : 'برای جلسه‌ای که شروع شده، می‌توانید عنوان، درس، مراقبان، روش برگزاری، مکان و توضیحات را اصلاح کنید.')
            ->fillForm(fn (ClassSession $record): array => [
                ...$record->only(['title', 'subject_id', 'location', 'note']),
                'mode' => $record->deliveryMode()->value,
                'date' => $record->starts_at->toDateString(),
                'start_time' => $record->starts_at->format('H:i'),
                'end_time' => $record->ends_at->format('H:i'),
                'teacher_ids' => $record->teachers->modelKeys(),
            ])
            ->stickyModalFooter()
            ->schema(fn (ClassSession $record): array => [self::form($record->classroom, $record)])
            ->action(function (ClassSession $record, array $data, SessionPlanner $planner): void {
                abort_unless(SessionPlanner::canManage($record->classroom), 403);

                SessionActions::attempt(
                    fn () => $planner->updateExamSession($record->classroom, $record, $data),
                    'جلسه آزمون به‌روز شد.',
                );

                $record->refresh();
            });
    }

    private static function form(Classroom $classroom, ?ClassSession $session = null): Grid
    {
        $canChangeTime = $session === null || ($session->status === SessionStatus::Scheduled && $session->starts_at->isFuture());

        return Grid::make(['@xs' => 2])
            ->gridContainer()
            ->schema([
                ...($session === null ? [
                    Toggle::make('is_shared')
                        ->label('جلسه آزمون مشترک')
                        ->live()
                        ->columnSpanFull(),
                    Select::make('additional_classroom_ids')
                        ->label('کلاس‌های دیگر')
                        ->helperText('کلاس فعلی خودکار اضافه می‌شود. جلسه در تقویم همهٔ کلاس‌های انتخاب‌شده ثبت می‌شود.')
                        ->placeholder('کلاس‌ها را انتخاب کنید')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Classroom::query()->whereKeyNot($classroom->getKey())->orderBy('title')->get()
                            ->filter(SessionPlanner::canManage(...))->pluck('title', 'id')->all())
                        ->visible(fn (Get $get): bool => (bool) $get('is_shared'))
                        ->required()
                        ->validationMessages(['required' => 'حداقل یک کلاس دیگر انتخاب کنید.'])
                        ->columnSpanFull(),
                ] : []),
                TextInput::make('title')->label('عنوان جلسه')->maxLength(255)->columnSpanFull(),
                DatePicker::make('date')
                    ->label('تاریخ')
                    ->disabled(! $canChangeTime)
                    ->jalali()
                    ->prefixIcon(Heroicon::OutlinedCalendarDays)
                    ->required(),
                Select::make('subject_id')
                    ->label('درس')
                    ->placeholder('درس را انتخاب کنید')
                    ->options(fn (): array => Subject::options($session?->subject_id))
                    ->searchable(),
                TimePicker::make('start_time')
                    ->label('ساعت شروع')
                    ->disabled(! $canChangeTime)
                    ->seconds(false)
                    ->rules(['date_format:H:i,H:i:s'])
                    ->required(),
                TimePicker::make('end_time')
                    ->label('ساعت پایان')
                    ->disabled(! $canChangeTime)
                    ->seconds(false)
                    ->rules(['date_format:H:i,H:i:s'])
                    ->after('start_time')
                    ->required(),
                Select::make('teacher_ids')
                    ->label('مراقبان')
                    ->placeholder('مراقبان را جست‌وجو کنید')
                    ->hidden($session !== null && ! app()->bound(EmployeeDirectory::class))
                    ->helperText('کارکنان همهٔ '.config('madreseyeto.tenant_plural_label').' را می‌توانید با نام جست‌وجو کنید.')
                    ->multiple()
                    ->searchable()
                    ->options(fn (SessionPlanner $planner): array => self::invigilatorOptions($classroom, $planner))
                    ->getSearchResultsUsing(fn (string $search, SessionPlanner $planner): array => self::invigilatorOptions($classroom, $planner, $search))
                    ->getOptionLabelsUsing(fn (array $values, SessionPlanner $planner): array => self::invigilatorOptions($classroom, $planner, selected: $values)
                        + ($session?->teachers->whereIn('id', $values)->pluck('name', 'id')->all() ?? []))
                    ->columnSpanFull(),
                SessionActions::modeField($classroom->mode)->columnSpan(1),
                SessionActions::locationField(),
                Textarea::make('note')
                    ->label('توضیحات')
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @param  list<int|string>|null  $selected
     * @return array<int, string>
     */
    private static function invigilatorOptions(Classroom $classroom, SessionPlanner $planner, string $search = '', ?array $selected = null): array
    {
        abort_unless(SessionPlanner::canManage($classroom), 403);

        return $planner->invigilatorOptions($search, $selected);
    }
}
