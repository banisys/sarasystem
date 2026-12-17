<?php

namespace Modules\Class\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Class\Enums\DescriptiveLevel;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSchedule;
use Modules\Class\Models\Score;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Models\Subject;
use Modules\Class\Support\Grading\AcademicGrading;
use Modules\Class\Support\Grading\GradingProfile;

/**
 * Scores for the subjects of a class and a grading period in its term.
 * Subject teachers enter them until the period closes or is published.
 * Class editors can correct them at any time.
 */
class ScoreBook
{
    public const MAX_SCORE = 20;

    public function __construct(private readonly ?AcademicGrading $academicGrading = null) {}

    public function profileOf(Classroom $classroom): GradingProfile
    {
        return $this->academicGrading?->profileFor($classroom) ?? $this->classroomProfile($classroom);
    }

    /** @param list<int> $scoredSubjectIds */
    public function classroomProfile(Classroom $classroom, array $scoredSubjectIds = []): GradingProfile
    {
        $scheduledSubjectIds = ClassSchedule::withoutTenantScope()
            ->where('tenant_id', $classroom->tenant_id)
            ->where('classroom_id', $classroom->getKey())
            ->whereNotNull('subject_id')
            ->select('subject_id');

        $subjects = Subject::definedSubjects()
            ->where(fn (Builder $query) => $query->whereIn('id', $scheduledSubjectIds)->orWhereKey($scoredSubjectIds))
            ->get()
            ->map(fn (Subject $subject): array => [
                'id' => $subject->getKey(),
                'title' => $subject->title,
                'coefficient' => 1.0,
            ]);

        return new GradingProfile(ScoreScale::Numeric, $subjects);
    }

    /**
     * The class's current attendees, by name.
     *
     * @return Collection<int, User>
     */
    public function learners(Classroom $classroom): Collection
    {
        $ids = ClassMember::withoutTenantScope()->where('tenant_id', $classroom->tenant_id)->where('classroom_id', $classroom->getKey())->current()->attendees()->pluck('user_id');

        return User::query()->whereKey($ids)->orderBy('name')->get();
    }

    /**
     * Score periods of the class's term.
     *
     * @return Collection<int, ScorePeriod>
     */
    public function periodsOf(Classroom $classroom): Collection
    {
        return $classroom->term_id === null ? collect() : ScorePeriod::definedPeriods()->where('term_id', $classroom->term_id)->get();
    }

    public function teaches(User $user, Classroom $classroom, int $subjectId): bool
    {
        return ClassSchedule::withoutTenantScope()
            ->where('tenant_id', $classroom->tenant_id)
            ->where('classroom_id', $classroom->getKey())
            ->where('subject_id', $subjectId)
            ->whereHas('teachers', fn (Builder $teachers) => $teachers->whereKey($user->getKey()))
            ->exists();
    }

    /**
     * The class's subjects whose scores the user may see: all for its editors,
     * their own for its teachers.
     *
     * @return Collection<int, array{id: int, title: string, coefficient: float}>
     */
    public function subjectsFor(User $user, Classroom $classroom): Collection
    {
        $subjects = $this->profileOf($classroom)->subjects;

        return $user->can('update', $classroom)
            ? $subjects
            : $subjects->filter(fn (array $subject): bool => $this->teaches($user, $classroom, $subject['id']))->values();
    }

    /**
     * Why the user can't enter the subject's scores for the period in the
     * class now, or null.
     */
    public function refusal(User $user, Classroom $classroom, ScorePeriod $period, int $subjectId): ?string
    {
        return $this->entryRefusal($user, $classroom, $period, $subjectId, $this->profileOf($classroom));
    }

    private function entryRefusal(User $user, Classroom $classroom, ScorePeriod $period, int $subjectId, GradingProfile $profile): ?string
    {
        if ($period->term_id !== $classroom->term_id) {
            return 'این دوره‌ی نمره‌دهی برای ترم این کلاس نیست.';
        }

        if (! $profile->subjects->contains('id', $subjectId)) {
            return 'این درس در فهرست درس‌های این کلاس نیست.';
        }

        if ($user->can('update', $classroom)) {
            return null;
        }

        if (! $this->teaches($user, $classroom, $subjectId)) {
            return 'شما مدرس این درس در این کلاس نیستید.';
        }

        if (! $period->isOpenForTeachers()) {
            return 'ثبت نمره‌ی این دوره بسته است.';
        }

        return null;
    }

    /**
     * @return Collection<int, array{classroom: Classroom, subject_id: int, subject: string}>
     */
    public function assignmentsOf(User $user): Collection
    {
        $schedules = ClassSchedule::query()
            ->whereHas('teachers', fn (Builder $teachers) => $teachers->whereKey($user->getKey()))
            ->whereNotNull('subject_id')->with('classroom')->get()
            ->filter(fn (ClassSchedule $schedule): bool => $schedule->classroom?->term_id !== null);

        return $schedules->groupBy('classroom_id')->flatMap(function (Collection $schedules): Collection {
            $classroom = $schedules->first()->classroom;
            $subjects = $this->profileOf($classroom)->subjects->whereIn('id', $schedules->pluck('subject_id'))->unique('id');

            return $subjects->map(fn (array $subject): array => [
                'classroom' => $classroom,
                'subject_id' => $subject['id'],
                'subject' => $subject['title'],
            ])->values();
        })->sortBy(fn (array $assignment): string => $assignment['classroom']->title.' '.$assignment['subject'])->values();
    }

    /**
     * @return Collection<int, Score> by user id
     */
    public function scores(Classroom $classroom, ScorePeriod $period, int $subjectId): Collection
    {
        return $this->periodScores($classroom, $period)->where('subject_id', $subjectId)->get()->keyBy('user_id');
    }

    /** @return Collection<int, Score> by subject id */
    public function scoresForLearner(Classroom $classroom, ScorePeriod $period, int $userId): Collection
    {
        return $this->periodScores($classroom, $period)->where('user_id', $userId)->get()->keyBy('subject_id');
    }

    /**
     * How many of the learners have a score or level in each subject. Where the
     * period takes a continuous score too, both are needed.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, int> by subject id
     */
    public function enteredCounts(Classroom $classroom, ScorePeriod $period, array $userIds): Collection
    {
        return $this->periodScores($classroom, $period)
            ->whereIn('user_id', $userIds)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereNotNull('score')
                    ->when($period->has_continuous_score, fn (Builder $query) => $query->whereNotNull('continuous_score')))
                ->orWhereNotNull('level'))
            ->groupBy('subject_id')
            ->selectRaw('subject_id, count(*) as entered')
            ->pluck('entered', 'subject_id');
    }

    /** @return Builder<Score> */
    private function periodScores(Classroom $classroom, ScorePeriod $period): Builder
    {
        return Score::withoutTenantScope()->where('tenant_id', $classroom->tenant_id)->where('period_id', $period->getKey())
            ->inGradingScope($this->classroomScope($classroom));
    }

    /**
     * Saves a subject's scores; a row with no score, level or note removes it.
     * A saved continuous score stays when the row leaves it out or the period
     * doesn't take one.
     *
     * @param  array<int, array{continuous_score?: int|float|string|null, score?: int|float|string|null, level?: DescriptiveLevel|string|null, note?: string|null}>  $rows  user id => row
     *
     * @throws ScoreBookException
     */
    public function record(Classroom $classroom, ScorePeriod $period, int $subjectId, array $rows, User $by): void
    {
        $academicProfile = $this->academicGrading?->profileFor($classroom);
        $profile = $academicProfile ?? $this->classroomProfile($classroom);

        $numeric = $profile->scale === ScoreScale::Numeric;
        $classroomScoped = $academicProfile === null;

        DB::transaction(function () use ($classroom, $period, $subjectId, $rows, $by, $profile, $numeric, $classroomScoped): void {
            // A period cannot be published while scores authorized under its prior state are being saved.
            $period = ScorePeriod::definedPeriods()->sharedLock()->findOrFail($period->getKey());

            if (($refusal = $this->entryRefusal($by, $classroom, $period, $subjectId, $profile)) !== null) {
                throw new ScoreBookException($refusal);
            }

            if (array_diff(array_keys($rows), $this->learners($classroom)->modelKeys()) !== []) {
                throw new ScoreBookException('فقط '.config('madreseyeto.learner_plural_label').'ی این کلاس نمره می‌گیرند.');
            }

            foreach ($rows as $userId => $row) {
                $score = $numeric && filled($row['score'] ?? null) ? (float) $row['score'] : null;
                $level = ! $numeric && filled($row['level'] ?? null)
                    ? ($row['level'] instanceof DescriptiveLevel ? $row['level'] : DescriptiveLevel::from($row['level']))
                    : null;
                $note = filled($row['note'] ?? null) ? trim($row['note']) : null;

                $key = [
                    'tenant_id' => $classroom->tenant_id,
                    'period_id' => $period->getKey(),
                    'user_id' => $userId,
                    'subject_id' => $subjectId,
                    'is_classroom_scoped' => $classroomScoped,
                ];
                if ($classroomScoped) {
                    $key['classroom_id'] = $classroom->getKey();
                }

                $existing = Score::withoutTenantScope()->where($key)->first();
                $existingContinuous = $existing?->continuous_score === null ? null : (float) $existing->continuous_score;
                $continuous = match (true) {
                    ! $period->hasContinuousScoreOn($profile->scale), ! array_key_exists('continuous_score', $row) => $existingContinuous,
                    filled($row['continuous_score']) => (float) $row['continuous_score'],
                    default => null,
                };

                foreach ([$continuous, $score] as $value) {
                    if ($value !== null && ($value < 0 || $value > self::MAX_SCORE)) {
                        throw new ScoreBookException('نمره باید بین ۰ و '.self::MAX_SCORE.' باشد.');
                    }
                }

                if ($continuous === null && $score === null && $level === null && $note === null) {
                    $existing?->delete();

                    continue;
                }

                if ($existing !== null && $existing->level === $level && $existing->note === $note && $existingContinuous === $continuous
                    && ($existing->score === null ? $score === null : (float) $existing->score === $score)) {
                    continue;
                }

                Score::withoutTenantScope()->updateOrCreate($key, [
                    'classroom_id' => $classroom->getKey(),
                    'continuous_score' => $continuous,
                    'score' => $score,
                    'level' => $level,
                    'note' => $note,
                    'entered_by_id' => $by->getKey(),
                    'entered_at' => now(),
                ]);
            }
        });
    }

    private function classroomScope(Classroom $classroom): ?int
    {
        return $this->academicGrading?->profileFor($classroom) === null ? $classroom->getKey() : null;
    }
}
