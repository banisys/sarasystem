<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Class\Enums\DescriptiveLevel;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Services\ScoreBook;
use Modules\Class\Services\ScoreBookException;
use Modules\Class\Support\Grading\GradingProfile;

class ClassMemberScores extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ClassroomResource::class;

    protected static ?string $title = 'ثبت نمرات';

    #[Locked]
    public int $memberId;

    #[Locked]
    public ?int $loadedPeriodId = null;

    /** @var array<int, array{continuous_score?: string|null, score?: string|null, level?: string|null, note: string|null}> */
    #[Locked]
    public array $loadedRows = [];

    /** @var array<string, mixed> */
    public array $data = [];

    protected ?ClassMember $classMember = null;

    protected ?GradingProfile $gradingProfile = null;

    public static function canAccess(array $parameters = []): bool
    {
        $classroom = $parameters['record'] ?? null;

        return $classroom instanceof Classroom
            && ClassroomResource::canView($classroom)
            && ClassroomResource::canEdit($classroom);
    }

    public function mount(int|string $record, int|string $member): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(static::canAccess(['record' => $this->record]), 403);

        $memberId = filter_var($member, FILTER_VALIDATE_INT);
        abort_if($memberId === false, 404);
        $this->memberId = $memberId;
        $this->member();
        $this->form->fill();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(['record' => $this->getRecord()]), 403);
        $this->member();
    }

    public function getHeading(): string
    {
        return $this->getTitle().' — '.$this->member()->user->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->extraAttributes(['novalidate' => true])
                ->footer([
                    Action::make('save')
                        ->label('ذخیرهٔ نمرات')
                        ->submit('save')
                        ->visible(fn (): bool => $this->loadedPeriodId !== null && $this->profile()->subjects->isNotEmpty()),
                ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $periods = app(ScoreBook::class)->periodsOf($this->classroom())->pluck('title', 'id')->all();
        $profile = $this->profile();
        $emptyMessage = match (true) {
            $periods === [] => 'برای ترم این کلاس دورهٔ نمره‌دهی تعریف نشده است.',
            $profile->subjects->isEmpty() => 'برای این کلاس درسی برای نمره‌دهی تعریف نشده است.',
            default => null,
        };

        if ($emptyMessage !== null) {
            return $schema->components([Text::make($emptyMessage)]);
        }

        return $schema->statePath('data')->components([
            Select::make('period_id')
                ->label('دورهٔ نمره‌دهی')
                ->options($periods)
                ->required()
                ->live()
                ->afterStateUpdated(fn (mixed $state) => $this->loadPeriod($state)),
            ...$profile->subjects->unique('id')->map(fn (array $subject): Section => Section::make($subject['title'])
                ->key('subject-'.$subject['id'])
                ->statePath('rows.'.$subject['id'])
                ->compact()
                ->columns(fn (): int => $this->takesContinuousScores() ? 4 : 3)
                ->visible(fn (): bool => $this->loadedPeriodId !== null)
                ->schema([
                    ...($profile->scale === ScoreScale::Numeric ? [
                        $this->scoreInput('continuous_score')->label('نمرهٔ مستمر از ۲۰')->visible(fn (): bool => $this->takesContinuousScores()),
                        $this->scoreInput('score')->label(fn (): string => $this->takesContinuousScores() ? 'نمرهٔ پایانی از ۲۰' : 'نمره از ۲۰'),
                    ] : [Select::make('level')->label('ارزشیابی')->options(DescriptiveLevel::class)]),
                    TextInput::make('note')->label('توضیح')->rule('string')->trim()->maxLength(255)->columnSpan(2),
                ]))->all(),
        ]);
    }

    private function scoreInput(string $name): TextInput
    {
        return TextInput::make($name)->numeric()->minValue(0)->maxValue(ScoreBook::MAX_SCORE)->step(0.25);
    }

    public function save(ScoreBook $book): void
    {
        $classroom = $this->classroom();
        abort_unless(static::canAccess(['record' => $classroom]), 403);

        $member = $this->member();
        $data = $this->form->getState();
        $period = $this->findPeriod($this->loadedPeriodId);

        if ($period === null || (string) ($data['period_id'] ?? '') !== (string) $period->getKey()) {
            throw ValidationException::withMessages(['data.period_id' => 'یک دورهٔ نمره‌دهی از ترم این کلاس انتخاب کنید.']);
        }

        /** @var User $editor */
        $editor = auth()->user();

        try {
            DB::transaction(function () use ($book, $classroom, $period, $member, $editor, $data): void {
                foreach (array_intersect_key($data['rows'] ?? [], $this->loadedRows) as $subjectId => $row) {
                    if ($this->comparableRow($row) !== $this->comparableRow($this->loadedRows[$subjectId])) {
                        $book->record($classroom, $period, $subjectId, [$member->user_id => $row], $editor);
                    }
                }
            });
        } catch (ScoreBookException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->loadPeriod($period->getKey());
        Notification::make()->title('نمرات ذخیره شد.')->success()->send();
    }

    /** @return array<string, string> */
    private function comparableRow(array $row): array
    {
        return array_map(fn (mixed $value): string => $value instanceof DescriptiveLevel ? $value->value : (string) $value, $row);
    }

    private function loadPeriod(mixed $value): void
    {
        $period = $this->findPeriod($value);
        $this->loadedPeriodId = $period?->getKey();
        $this->loadedRows = [];

        if ($period !== null) {
            $scores = app(ScoreBook::class)->scoresForLearner($this->classroom(), $period, $this->member()->user_id);
            $profile = $this->profile();

            $this->loadedRows = $profile->subjects->mapWithKeys(function (array $subject) use ($profile, $scores): array {
                $score = $scores->get($subject['id']);
                $grade = $profile->scale === ScoreScale::Numeric
                    ? [...($this->takesContinuousScores() ? ['continuous_score' => $score?->continuous_score] : []), 'score' => $score?->score]
                    : ['level' => $score?->level?->value];

                return [$subject['id'] => [...$grade, 'note' => $score?->note]];
            })->all();
        }

        $this->data['rows'] = $this->loadedRows;
    }

    private function takesContinuousScores(): bool
    {
        $periodId = $this->loadedPeriodId;

        return (bool) once(fn (): ?ScorePeriod => $this->findPeriod($periodId))?->hasContinuousScoreOn($this->profile()->scale);
    }

    private function findPeriod(mixed $value): ?ScorePeriod
    {
        $periodId = filter_var($value, FILTER_VALIDATE_INT);
        $termId = $this->classroom()->term_id;

        return $periodId === false || $termId === null
            ? null
            : ScorePeriod::definedPeriods()->where('term_id', $termId)->find($periodId);
    }

    private function member(): ClassMember
    {
        return $this->classMember ??= $this->classroom()->members()
            ->current()->attendees()->with('user')->findOrFail($this->memberId);
    }

    private function profile(): GradingProfile
    {
        return $this->gradingProfile ??= app(ScoreBook::class)->profileOf($this->classroom());
    }

    private function classroom(): Classroom
    {
        /** @var Classroom */
        return $this->getRecord();
    }
}
