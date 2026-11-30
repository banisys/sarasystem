<?php

namespace Modules\Class\Services;

use Ariaieboy\Jalali\Jalali;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Class\Models\Term;

/**
 * The organization's terms on one time axis (ADR 0170): every term's range,
 * its length and classes, and the term in progress today.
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
     * }
     */
    public function build(): array
    {
        $today = today()->toDateString();

        $rows = Term::definedTerms()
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
            ->values();

        return [
            'today' => $today,
            'range' => [
                'from' => $rows->min('starts_on'),
                'to' => $rows->max('ends_on'),
            ],
            'totals' => [
                'terms' => $rows->count(),
                'active' => $rows->where('is_active', true)->count(),
                'classrooms' => (int) $rows->sum('classrooms'),
            ],
            'terms' => $rows->all(),
        ];
    }

    private static function jalali(CarbonInterface $date): string
    {
        return Jalali::fromCarbon(Carbon::instance($date))->format('Y/m/d');
    }
}
