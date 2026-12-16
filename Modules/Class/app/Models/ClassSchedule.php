<?php

namespace Modules\Class\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Class\Database\Factories\ClassScheduleFactory;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\Frequency;
use Modules\Class\Enums\Weekday;

/**
 * When a class meets (ADR 0023): a rule that repeats once, daily, weekly or
 * monthly (Jalali months) between two dates, at a time, optionally for a
 * subject with teachers (ADR 0068) and in another place than the class's, following
 * a teaching plan (ADR 0025). Its sessions are built when it is saved
 * (SessionPlanner), except on the days whose session was deleted by hand
 * (ADR 0066).
 *
 * @property list<int> $weekdays
 * @property list<string>|null $skipped_dates
 */
#[Fillable([
    'online_room_id',
    'tenant_id', 'classroom_id', 'subject_id', 'teaching_plan_id', 'frequency', 'interval', 'weekdays', 'month_day', 'month_week',
    'starts_on', 'ends_on', 'start_time', 'end_time', 'mode', 'location', 'skipped_dates',
])]
class ClassSchedule extends Model
{
    /** @use HasFactory<ClassScheduleFactory> */
    use BelongsToTenant, HasFactory;

    protected static function newFactory(): ClassScheduleFactory
    {
        return ClassScheduleFactory::new();
    }

    /**
     * E.g. «هر ۲ هفته: شنبه، دوشنبه · 08:00 تا 09:30».
     */
    public function summary(): string
    {
        $days = implode('، ', array_map(fn (Weekday $day): string => $day->getLabel(), $this->sortedWeekdays()));
        $every = $this->interval > 1 ? "هر {$this->interval} {$this->frequency->unit()}" : $this->frequency->getLabel();

        $when = match ($this->frequency) {
            Frequency::Once => 'یک بار',
            Frequency::Daily => $every.($days !== '' && count($this->weekdays) < 7 ? " ({$days})" : ''),
            Frequency::Weekly => "{$every}: {$days}",
            Frequency::Monthly => $this->month_week !== null
                ? "{$every}، ".($this->month_week === -1 ? 'آخرین' : self::ordinal($this->month_week))." {$days} ماه"
                : "{$every}، روز {$this->month_day} ماه",
        };

        return $when.' · '.substr((string) $this->start_time, 0, 5).' تا '.substr((string) $this->end_time, 0, 5);
    }

    /**
     * @return list<Weekday>
     */
    public function sortedWeekdays(): array
    {
        $days = array_map(fn (int $day): Weekday => Weekday::from($day), $this->weekdays ?? []);
        usort($days, fn (Weekday $a, Weekday $b): int => $a->position() <=> $b->position());

        return $days;
    }

    private static function ordinal(int $number): string
    {
        return [1 => 'اولین', 2 => 'دومین', 3 => 'سومین', 4 => 'چهارمین'][$number] ?? (string) $number;
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<ClassOnlineRoom, $this>
     */
    public function onlineRoom(): BelongsTo
    {
        return $this->belongsTo(ClassOnlineRoom::class);
    }

    /**
     * The per-class schedules edited together, or this schedule on its own.
     *
     * @return Builder<ClassSchedule>
     */
    public function groupSchedules(): Builder
    {
        return self::withoutTenantScope()->where('tenant_id', $this->tenant_id)
            ->when($this->shared_group_id === null,
                fn (Builder $query) => $query->whereKey($this->getKey()),
                fn (Builder $query) => $query->where('shared_group_id', $this->shared_group_id),
            );
    }

    /**
     * Subjects are the primary tenant's.
     *
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withoutGlobalScope(TenantScope::class);
    }

    /**
     * Given to its sessions (ADR 0068).
     *
     * @return BelongsToMany<User, $this>
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'class_schedule_teachers', 'schedule_id', 'user_id')->orderBy('users.name');
    }

    /**
     * Plans are the primary tenant's.
     *
     * @return BelongsTo<TeachingPlan, $this>
     */
    public function teachingPlan(): BelongsTo
    {
        return $this->belongsTo(TeachingPlan::class)->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return HasMany<ClassSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class, 'schedule_id');
    }

    protected function casts(): array
    {
        return [
            'frequency' => Frequency::class,
            'mode' => ClassMode::class,
            'interval' => 'integer',
            'weekdays' => 'array',
            'month_day' => 'integer',
            'month_week' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'skipped_dates' => 'array',
        ];
    }
}
