<?php

namespace Modules\Exam\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\Exam\Enums\ResultVisibility;
use Modules\Exam\Models\Exam;
use Modules\Exam\Models\ExamGroup;
use Modules\Exam\Support\ExamContexts;

class ExamPerformance
{
    public function __construct(private ExamContexts $contexts) {}

    /**
     * @param  (Closure(Builder<Exam>): Builder<Exam>)|null  $scope
     * @return array<string, mixed>
     */
    public function report(User $user, mixed $group, ?Closure $scope = null): array
    {
        $groups = $this->groups($user, $scope)->latest('id')->get(['id', 'title']);
        $groupId = filter_var($group, FILTER_VALIDATE_INT);
        $selected = $groups->find($groupId ?: 0) ?? $groups->first();

        return [
            'groups' => $groups,
            'selectedGroup' => $selected?->id,
            'subjects' => $selected === null ? [] : $this->results($user, $selected, $scope),
        ];
    }

    /** @return Builder<ExamGroup> */
    public function groups(User $user, ?Closure $scope = null): Builder
    {
        $exams = $this->eligibleExams($user);

        return ExamGroup::query()->whereIn('id', ($scope ? $scope($exams) : $exams)->select('exam_group_id'));
    }

    /** @return list<array{key: string, title: string, exams: list<array{id: int, title: string, score: float, total_score: float, started_at: string, session: array{title: ?string, classroom: string, starts_at: string, ends_at: string}|null}>}> */
    public function results(User $user, ExamGroup $group, ?Closure $scope = null): array
    {
        $exams = $this->eligibleExams($user);
        $exams = ($scope ? $scope($exams) : $exams)->whereBelongsTo($group);

        return $this->subjectScores($user, $exams);
    }

    /**
     * The caller must authorize the learner and restrict the report to the staff member's assignments.
     *
     * @param  Closure(Builder<Exam>): Builder<Exam>  $scope
     * @return list<array{key: string, title: string, exams: list<array{id: int, title: string, score: float, total_score: float, started_at: string, session: array{title: ?string, classroom: string, starts_at: string, ends_at: string}|null}>}>
     */
    public function staffResults(User $user, Closure $scope): array
    {
        return $this->subjectScores($user, $scope(Exam::query()->where('is_practice', false)));
    }

    /**
     * @param  Builder<Exam>  $exams
     * @return list<array{key: string, title: string, exams: list<array{id: int, title: string, score: float, total_score: float, started_at: string, session: array{title: ?string, classroom: string, starts_at: string, ends_at: string}|null}>}>
     */
    private function subjectScores(User $user, Builder $exams): array
    {
        $finishedAttempts = fn ($query) => $query->whereBelongsTo($user)->finished();
        $exams = $exams->whereHas('attempts', $finishedAttempts)
            ->with(['attempts' => fn ($query) => $finishedAttempts($query)
                ->latest('id')->limit(1)->select('id', 'exam_id', 'score', 'started_at')])
            ->orderByRaw('starts_at desc nulls last')->orderByDesc('id')
            ->get(['id', 'title', 'total_score', 'context_type', 'context_id'])
            ->filter(fn (Exam $exam): bool => $exam->attempts->first()?->score !== null);

        $detailsByType = $exams->whereNotNull('context_type')->groupBy('context_type')
            ->map(fn ($exams, string $type): array => $this->contexts->performanceDetailsFor($type, $exams->pluck('context_id')->unique()->values()->all()));

        $report = [];
        foreach ($exams as $exam) {
            $attempt = $exam->attempts->first();
            $details = $detailsByType[$exam->context_type][$exam->context_id] ?? [];
            $subject = $details['subject'] ?? null;
            $key = $subject === null ? 'no-subject' : $exam->context_type.':'.$subject['id'];
            $report[$key] ??= ['key' => $key, 'title' => $subject['title'] ?? 'آزمون‌های بدون درس', 'exams' => []];
            $report[$key]['exams'][] = [
                'id' => $exam->id,
                'title' => $exam->title,
                'score' => $attempt->score,
                'total_score' => $exam->total_score,
                'started_at' => $attempt->started_at->toIso8601String(),
                'session' => $details['session'] ?? null,
            ];
        }

        return array_values($report);
    }

    /** @return Builder<Exam> */
    private function eligibleExams(User $user): Builder
    {
        return Exam::query()->published()->forParticipant($user)
            ->where('is_practice', false)
            ->whereIn('result_visibility', [ResultVisibility::Score, ResultVisibility::ScoreWithAnswers]);
    }
}
