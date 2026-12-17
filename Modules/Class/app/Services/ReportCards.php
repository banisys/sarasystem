<?php

namespace Modules\Class\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Support\PersianPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Class\Enums\AttendanceStatus;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Models\Attendance;
use Modules\Class\Models\HomeworkSubmission;
use Modules\Class\Models\Score;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Support\Grading\AcademicGrading;
use Modules\Class\Support\Grading\ReportCardContext;

class ReportCards
{
    public function __construct(private readonly ScoreBook $book, private readonly ?AcademicGrading $academicGrading = null) {}

    /**
     * @return array{learner: string, national_code: ?string, tenant: string, year: string, period: string, grade: ?string, major: ?string, classroom: ?string, scale: ScoreScale, has_continuous_score: bool, rows: list<array{subject: string, coefficient: string, continuous: ?string, final: ?string, result: ?string, note: ?string}>, average: ?string, absences: int, excused: int, lates: int, homework_average: ?string, is_published: bool}
     */
    public function build(ReportCardContext $context, ScorePeriod $period): array
    {
        $scale = $context->profile->scale;
        $scores = Score::withoutTenantScope()
            ->where('tenant_id', $context->tenant->getKey())
            ->where('period_id', $period->getKey())
            ->where('user_id', $context->learner->getKey())
            ->inGradingScope($context->classroomId)
            ->get()->keyBy('subject_id');

        $subjects = $context->profile->subjects;
        $rows = $subjects->map(function (array $subject) use ($scores, $scale, $period): array {
            /** @var Score|null $score */
            $score = $scores->get($subject['id']);
            $result = $period->resultOf($score);

            return [
                'subject' => $subject['title'],
                'coefficient' => self::number($subject['coefficient']),
                'continuous' => $score?->continuous_score !== null ? self::number($score->continuous_score) : null,
                'final' => $score?->score !== null ? self::number($score->score) : null,
                'result' => $scale === ScoreScale::Numeric
                    ? ($result !== null ? self::number($result) : null)
                    : $score?->level?->getLabel(),
                'note' => $score?->note,
            ];
        })->values()->all();

        [$absences, $excused, $lates] = $this->attendance($context, $period);

        return [
            'learner' => $context->learner->name,
            'national_code' => $context->learner->national_code,
            'tenant' => $context->tenant->name,
            'year' => $period->term->title,
            'period' => $period->title,
            'grade' => $context->grade,
            'major' => $context->major,
            'classroom' => $context->classroom,
            'scale' => $scale,
            'has_continuous_score' => $period->hasContinuousScoreOn($scale),
            'rows' => $rows,
            'average' => $scale === ScoreScale::Numeric ? $this->average($subjects, $scores->map($period->resultOf(...))) : null,
            'absences' => $absences,
            'excused' => $excused,
            'lates' => $lates,
            'homework_average' => $this->homeworkAverage($context, $period),
            'is_published' => $period->is_published,
        ];
    }

    /**
     * @return Collection<int, array{context: ReportCardContext, period: ScorePeriod}>
     */
    public function publishedFor(User $learner, Tenant $tenant, ?int $periodId = null): Collection
    {
        $academicRecords = $this->academicGrading?->recordsFor($learner, $tenant) ?? collect();
        $classroomScores = Score::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $learner->getKey())
            ->where('is_classroom_scoped', true)
            ->whereNotNull('classroom_id');
        $periods = ScorePeriod::definedPeriods()
            ->where('is_published', true)
            ->when($periodId !== null, fn (Builder $query) => $query->whereKey($periodId))
            ->where(fn (Builder $query) => $query
                ->whereIn('term_id', $academicRecords->keys())
                ->orWhereIn('id', (clone $classroomScores)->select('period_id')))
            ->with('term')->get();

        $scoresByPeriod = $classroomScores->whereIn('period_id', $periods->modelKeys())
            ->with('classroom')->get()->groupBy('period_id');

        return $periods->sortByDesc('starts_on')->flatMap(function (ScorePeriod $period) use ($learner, $tenant, $academicRecords, $scoresByPeriod): array {
            $context = $academicRecords->get($period->term_id);
            $cards = $context ? [['context' => $context, 'period' => $period]] : [];

            foreach ($scoresByPeriod->get($period->getKey(), collect())->groupBy('classroom_id') as $scores) {
                $classroom = $scores->first()->classroom;

                if ($classroom === null) {
                    continue;
                }

                $cards[] = [
                    'context' => new ReportCardContext(
                        learner: $learner,
                        tenant: $tenant,
                        profile: $this->book->classroomProfile($classroom, $scores->pluck('subject_id')->all()),
                        classroom: $classroom->title,
                        classroomId: $classroom->getKey(),
                    ),
                    'period' => $period,
                ];
            }

            return $cards;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $card  from build()
     */
    public function pdf(array $card): string
    {
        return PersianPdf::render("کارنامه {$card['learner']} - {$card['period']}", $this->html($card));
    }

    /**
     * @param  array<string, mixed>  $card  from build()
     */
    public function html(array $card): string
    {
        $cell = 'border:1px solid #999;padding:6px;';
        $head = collect([
            'نام' => $card['learner'], 'کد ملی' => $card['national_code'], config('madreseyeto.tenant_label') => $card['tenant'],
            ($card['grade'] === null ? 'ترم' : 'سال تحصیلی') => $card['year'], 'دوره' => $card['period'], 'پایه' => $card['grade'], 'رشته' => $card['major'], 'کلاس' => $card['classroom'],
        ])->filter()->map(fn (string $value, string $label): string => '<td style="'.$cell.'"><b>'.e($label).':</b> '.e($value).'</td>')->chunk(4)
            ->map(fn (Collection $row): string => '<tr>'.$row->join('').'</tr>')->join('');
        $numeric = $card['scale'] === ScoreScale::Numeric;
        $continuous = $card['has_continuous_score'];
        $rows = collect($card['rows'])->map(fn (array $row): string => '<tr><td style="'.$cell.'">'.e($row['subject']).'</td>'
            .($numeric ? '<td style="'.$cell.'text-align:center">'.e($row['coefficient']).'</td>' : '')
            .($continuous ? '<td style="'.$cell.'text-align:center">'.e($row['continuous'] ?? '-').'</td><td style="'.$cell.'text-align:center">'.e($row['final'] ?? '-').'</td>' : '')
            .'<td style="'.$cell.'text-align:center">'.e($row['result'] ?? '-').'</td><td style="'.$cell.'">'.e($row['note'] ?? '').'</td></tr>')->join('');

        $summary = collect([
            // Shabnam has no «—»; the PDF uses «-».
            $numeric ? 'معدل: '.($card['average'] ?? '-') : null,
            'غیبت: '.$card['absences'].($card['excused'] ? ' (+'.$card['excused'].' موجه)' : ''),
            'تأخیر: '.$card['lates'],
            $card['homework_average'] !== null ? 'میانگین تکالیف: '.$card['homework_average'].' از ۲۰' : null,
        ])->filter()->map(fn (string $item): string => e($item))->join(' &nbsp;|&nbsp; ');

        return '<h2 style="text-align:center">کارنامه‌ی '.e($card['period']).'</h2>'
            .'<table style="width:100%;border-collapse:collapse;margin-bottom:12px">'.$head.'</table>'
            .'<table style="width:100%;border-collapse:collapse"><tr style="background:#eee"><th style="'.$cell.'">درس</th>'
            .($numeric ? '<th style="'.$cell.'">ضریب</th>' : '')
            .($continuous ? '<th style="'.$cell.'">مستمر</th><th style="'.$cell.'">پایانی</th>' : '').'<th style="'.$cell.'">'.($numeric ? 'نمره' : 'ارزشیابی').'</th><th style="'.$cell.'">توضیح</th></tr>'
            .$rows.'</table><p style="margin-top:12px">'.$summary.'</p>';
    }

    /**
     * @param  array<string, mixed>  $card  from build()
     */
    public function fileName(array $card): string
    {
        return 'report-card-'.($card['national_code'] ?? 'learner').'.pdf';
    }

    /**
     * The weighted average of the scored subjects, or null.
     *
     * @param  Collection<int, array{id: int, title: string, coefficient: float}>  $subjects
     * @param  Collection<int, ?float>  $results  by subject id
     */
    private function average(Collection $subjects, Collection $results): ?string
    {
        $scored = $subjects->filter(fn (array $subject): bool => $results->get($subject['id']) !== null);
        $weights = $scored->sum('coefficient');

        if ($weights <= 0) {
            return null;
        }

        $sum = $scored->sum(fn (array $subject): float => $subject['coefficient'] * $results->get($subject['id']));

        return self::number(round($sum / $weights, 2));
    }

    /**
     * @return array{int, int, int} absences, excused, lates in the period
     */
    private function attendance(ReportCardContext $context, ScorePeriod $period): array
    {
        $counts = Attendance::withoutTenantScope()->where('class_attendances.tenant_id', $context->tenant->getKey())->where('user_id', $context->learner->getKey())
            ->whereNotNull('classroom_id')
            ->when($context->classroomId !== null, fn (Builder $query) => $query->where('classroom_id', $context->classroomId))
            ->whereHas('session', fn (Builder $session) => $session->withoutGlobalScopes()
                ->whereDate('starts_at', '>=', $period->starts_on)->whereDate('starts_at', '<=', $period->ends_on))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            (int) ($counts[AttendanceStatus::Absent->value] ?? 0),
            (int) ($counts[AttendanceStatus::Excused->value] ?? 0),
            (int) ($counts[AttendanceStatus::Late->value] ?? 0),
        ];
    }

    /**
     * Graded homework of the period's sessions, each out of 20, averaged.
     */
    private function homeworkAverage(ReportCardContext $context, ScorePeriod $period): ?string
    {
        $scores = HomeworkSubmission::withoutTenantScope()->where('class_homework_submissions.tenant_id', $context->tenant->getKey())
            ->where('user_id', $context->learner->getKey())
            ->when($context->classroomId !== null, fn (Builder $query) => $query->where('classroom_id', $context->classroomId))->whereNotNull('score')
            ->whereHas('session', fn (Builder $session) => $session->withoutGlobalScopes()
                ->whereDate('starts_at', '>=', $period->starts_on)->whereDate('starts_at', '<=', $period->ends_on))
            ->with(['session' => fn ($session) => $session->withoutGlobalScopes()])
            ->get()
            ->map(fn (HomeworkSubmission $submission): float => (float) $submission->score / max(1, $submission->session->homework_max_score ?? (int) config('class.homework.default_max_score')) * 20);

        return $scores->isEmpty() ? null : self::number(round($scores->avg(), 2));
    }

    /**
     * 18.50 → «18.5», 1.00 → «1».
     */
    private static function number(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
