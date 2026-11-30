<?php

namespace Modules\Class\Services;

use Ariaieboy\Jalali\Jalali;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Models\Term;

/**
 * The organization's terms and optional grading periods on one time axis (ADR 0170).
 */
class TermTimeline
{
    /**
     * @return array{
     *     today: string,
     *     range: array{from: ?string, to: ?string},
     *     totals: array{terms: int, active: int, classrooms: int},
     *     terms: list<array{
     *         id: int, title: string, starts_on: string, ends_on: string,
     *         starts_label: string, ends_label: string, days: int, weeks: int,
     *         classrooms: int, is_active: bool, is_current: bool,
     *     }>,
     *     score_periods: list<array{
     *         id: int, term_id: int, title: string, starts_on: string, ends_on: string,
     *         starts_label: string, ends_label: string,
     *     }>,
     * }
     */
    public function build(bool $includeTerms = true, bool $includeScorePeriods = false): array
    {
        $today = today()->toDateString();

        $terms = $includeTerms ? Term::definedTerms()
            ->withCount('classrooms')
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get()
            ->map(function (Term $term) use ($today): array {
                $startsOn = $term->starts_on->toDateString();
                $endsOn = $term->ends_on->toDateString();
                $days = (int) $term->starts_on->diffInDays($term->ends_on) + 1;

                return [
                    'id' => $term->getKey(),
                    'title' => $term->title,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                    'starts_label' => self::jalali($term->starts_on),
                    'ends_label' => self::jalali($term->ends_on),
                    'days' => $days,
                    'weeks' => (int) ceil($days / 7),
                    'classrooms' => (int) $term->classrooms_count,
                    'is_active' => (bool) $term->is_active,
                    'is_current' => $term->is_active && $startsOn <= $today && $endsOn >= $today,
                ];
            })
            ->values() : collect();

        $periods = $includeScorePeriods ? ScorePeriod::definedPeriods()
            ->reorder('starts_on')
            ->orderBy('id')
            ->get(['id', 'term_id', 'title', 'starts_on', 'ends_on'])
            ->map(fn (ScorePeriod $period): array => [
                'id' => $period->getKey(),
                'term_id' => $period->term_id,
                'title' => $period->title,
                'starts_on' => $period->starts_on->toDateString(),
                'ends_on' => $period->ends_on->toDateString(),
                'starts_label' => self::jalali($period->starts_on),
                'ends_label' => self::jalali($period->ends_on),
            ]) : collect();

        $rows = $terms->concat($periods);

        return [
            'today' => $today,
            'range' => [
                'from' => $rows->min('starts_on'),
                'to' => $rows->max('ends_on'),
            ],
            'totals' => [
                'terms' => $terms->count(),
                'active' => $terms->where('is_active', true)->count(),
                'classrooms' => (int) $terms->sum('classrooms'),
            ],
            'terms' => $terms->all(),
            'score_periods' => $periods->all(),
        ];
    }

    private static function jalali(CarbonInterface $date): string
    {
        return Jalali::fromCarbon(Carbon::instance($date))->format('Y/m/d');
    }
}
