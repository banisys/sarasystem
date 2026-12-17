<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use App\Models\User;
use App\Support\Identifiers;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Class\Enums\DescriptiveLevel;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\Score;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Services\ScoreBook;
use Modules\Class\Services\ScoreBookException;

/**
 * «ثبت نمرات کلاس» of a class (ADR 0234): one subject's scores in a score period
 * for the whole roster. The period and subject are kept in the URL.
 */
class ClassScoreBook extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ClassroomResource::class;

    protected static ?string $title = 'ثبت نمرات کلاس';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    #[Url(as: 'period')]
    public ?int $periodId = null;

    #[Locked]
    #[Url(as: 'subject')]
    public ?int $subjectId = null;

    /** @var array<int, array{continuous_score: string, score: string, level: string, note: string}> by user id */
    public array $rows = [];

    /** @var array<int, array{continuous_score: string, score: string, level: string, note: string}> as last read from the database */
    #[Locked]
    public array $loadedRows = [];

    public static function canAccess(array $parameters = []): bool
    {
        $classroom = $parameters['record'] ?? null;
        $user = auth()->user();

        return $classroom instanceof Classroom
            && $user instanceof User
            && $classroom->term_id !== null
            && ClassroomResource::canView($classroom)
            && app(ScoreBook::class)->subjectsFor($user, $classroom)->isNotEmpty();
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(static::canAccess(['record' => $this->record]), 403);

        $this->open($this->periodId, $this->subjectId);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(['record' => $this->getRecord()]), 403);
    }

    public function getHeading(): Htmlable
    {
        return new HtmlString(view('filament.admin.page-heading', [
            'title' => static::$title,
            'context' => $this->classroom()->title,
        ])->render());
    }

    public function getTitle(): string
    {
        return static::$title.' — '.$this->classroom()->title;
    }

    public function getBreadcrumb(): string
    {
        return static::$title;
    }

    /**
     * Shows a period and subject; one that isn't available here falls back to
     * the first open period and the first subject.
     */
    public function open(?int $periodId, ?int $subjectId): void
    {
        $periods = $this->periods();
        $subjects = $this->subjects();

        $this->periodId = ($periods->firstWhere('id', $periodId)
            ?? $periods->first(fn (ScorePeriod $period): bool => $period->isOpenForTeachers())
            ?? $periods->last())?->getKey();
        $this->subjectId = ($subjects->firstWhere('id', $subjectId) ?? $subjects->first())['id'] ?? null;

        $this->loadRows();
    }

    public function loadRows(): void
    {
        $period = $this->period();
        $scores = $period === null ? collect() : $this->book()->scores($this->classroom(), $period, (int) $this->subjectId);

        $this->loadedRows = $period === null ? [] : $this->book()->learners($this->classroom())
            ->mapWithKeys(function (User $learner) use ($scores): array {
                /** @var ?Score $score */
                $score = $scores->get($learner->getKey());

                return [$learner->getKey() => [
                    'continuous_score' => $score?->continuous_score === null ? '' : (string) (float) $score->continuous_score,
                    'score' => $score?->score === null ? '' : (string) (float) $score->score,
                    'level' => $score?->level?->value ?? '',
                    'note' => $score?->note ?? '',
                ]];
            })->all();
        $this->rows = $this->loadedRows;
        $this->resetValidation();
    }

    public function save(): void
    {
        $period = $this->period();
        abort_if($period === null, 404);

        $this->rows = array_map($this->normalizeRow(...), array_intersect_key($this->rows, $this->loadedRows));
        $scoreRules = ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.ScoreBook::MAX_SCORE];
        $this->validate([
            'rows.*.continuous_score' => $scoreRules,
            'rows.*.score' => $scoreRules,
            'rows.*.level' => ['nullable', Rule::enum(DescriptiveLevel::class)],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['rows.*.continuous_score' => 'نمرهٔ مستمر', 'rows.*.score' => 'نمره', 'rows.*.level' => 'ارزشیابی', 'rows.*.note' => 'توضیح']);

        // Only what changed here, so a colleague's scores saved meanwhile stay.
        $changed = array_filter($this->rows, fn (array $row, int $userId): bool => $row !== $this->loadedRows[$userId], ARRAY_FILTER_USE_BOTH);

        try {
            $this->book()->record($this->classroom(), $period, (int) $this->subjectId, $changed, $this->user());
        } catch (ScoreBookException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->loadRows();
        Notification::make()->title('نمره‌ها ذخیره شد.')->success()->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Saving validates first, which builds the schema; the data is read when it is shown.
            View::make('class::filament.score-book')->viewData(fn (): array => $this->scoreBookData()),
        ]);
    }

    /** @return array<string, mixed> */
    private function scoreBookData(): array
    {
        $period = $this->period();
        $classroom = $this->classroom();
        $scale = $this->book()->profileOf($classroom)->scale;
        $learners = $period === null ? collect() : $this->book()->learners($classroom)
            ->filter(fn (User $learner): bool => array_key_exists($learner->getKey(), $this->loadedRows));

        return [
            'periods' => $this->periods(),
            'period' => $period,
            'subjects' => $this->subjects(),
            'subject' => $this->subjects()->firstWhere('id', $this->subjectId),
            'learners' => $learners,
            'enteredCounts' => $period === null ? collect() : $this->book()->enteredCounts($classroom, $period, $learners->modelKeys()),
            'numeric' => $scale === ScoreScale::Numeric,
            'continuous' => (bool) $period?->hasContinuousScoreOn($scale),
            'levels' => DescriptiveLevel::cases(),
            'maxScore' => ScoreBook::MAX_SCORE,
            'refusal' => $period === null ? null : $this->book()->refusal($this->user(), $classroom, $period, (int) $this->subjectId),
        ];
    }

    /**
     * Accepts Persian digits and «۱۷٫۵», «17/5» or «17,5» for decimals.
     *
     * @return array{continuous_score: string, score: string, level: string, note: string}
     */
    private function normalizeRow(mixed $row): array
    {
        $text = fn (string $key): string => is_array($row) && is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
        $score = function (string $key) use ($text): string {
            $value = strtr(Identifiers::toLatinDigits($text($key)), ['٫' => '.', '/' => '.', ',' => '.', '،' => '.']);

            return is_numeric($value) && preg_match('/^\d+(\.\d{1,2})?$/', $value) ? (string) (float) $value : $value;
        };

        return [
            'continuous_score' => $score('continuous_score'),
            'score' => $score('score'),
            'level' => $text('level'),
            'note' => $text('note'),
        ];
    }

    /** @return Collection<int, ScorePeriod> */
    private function periods(): Collection
    {
        return once(fn (): Collection => $this->book()->periodsOf($this->classroom()));
    }

    /** @return Collection<int, array{id: int, title: string, coefficient: float}> */
    private function subjects(): Collection
    {
        return once(fn (): Collection => $this->book()->subjectsFor($this->user(), $this->classroom())->unique('id')->values());
    }

    private function period(): ?ScorePeriod
    {
        return $this->periods()->firstWhere('id', $this->periodId);
    }

    private function book(): ScoreBook
    {
        return app(ScoreBook::class);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function classroom(): Classroom
    {
        /** @var Classroom */
        return $this->getRecord();
    }
}
