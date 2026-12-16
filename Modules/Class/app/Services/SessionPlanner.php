<?php

namespace Modules\Class\Services;

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Support\EmployeeDirectory;
use Ariaieboy\Jalali\CalendarUtils;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\Frequency;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Enums\Weekday;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSchedule;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\Holiday;
use Modules\Class\Models\Subject;
use Modules\Class\Models\TeachingPlan;
use Modules\Class\Services\Online\OnlineRooms;
use Modules\Class\Support\Grading\AcademicGrading;

/**
 * Schedules and their sessions (ADR 0023). Saving a schedule checks it,
 * refuses clashes (one of its teachers, the class or the place busy at the
 * same time; several teachers per schedule and session, ADR 0068) and builds its sessions up to its last day, skipping holidays.
 * Building again keeps past sessions and those changed by hand, updates
 * the untouched future ones and adds or removes the rest. Holidays
 * changing rebuild the schedules they touch.
 */
class SessionPlanner
{
    /** At most this many sessions per schedule. */
    public const MAX_SESSIONS = 1000;

    public function __construct(
        private Recurrence $recurrence,
        private OnlineRooms $onlineRooms,
        private ?AcademicGrading $academicGrading = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function subjectOptions(Classroom $classroom, ?int $including = null): array
    {
        $options = Subject::options($including);
        $profile = $this->academicGrading?->profileFor($classroom);

        return $profile === null ? $options : array_intersect_key($options, $profile->subjects->keyBy('id')->all());
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ClassException
     */
    public function saveSchedule(?ClassSchedule $schedule, Classroom $classroom, array $data): ClassSchedule
    {
        return DB::transaction(function () use ($schedule, $classroom, $data): ClassSchedule {
            $creatingSharedSchedule = $schedule === null && ($data['is_shared'] ?? false);
            $additionalIds = $creatingSharedSchedule
                ? self::ids($data['additional_classroom_ids'] ?? [])
                : [];
            $additionalIds = array_values(array_diff($additionalIds, [$classroom->getKey()]));
            if ($creatingSharedSchedule && $additionalIds === []) {
                throw new ClassException('حداقل یک کلاس دیگر انتخاب کنید.');
            }

            if ($schedule !== null && ($schedule->classroom_id !== $classroom->getKey() || $schedule->tenant_id !== $classroom->tenant_id)) {
                throw new ClassException('برنامه درسی این کلاس پیدا نشد.');
            }

            $schedules = $schedule?->groupSchedules()->orderBy('id')->lockForUpdate()->get()->keyBy('classroom_id') ?? collect();
            if ($schedule !== null && ! $schedules->has($classroom->getKey())) {
                throw new ClassException('برنامه درسی این کلاس پیدا نشد.');
            }

            $ids = array_unique([$classroom->getKey(), ...$additionalIds, ...$schedules->keys()]);
            $classrooms = Classroom::withoutTenantScope()->where('tenant_id', $classroom->tenant_id)->whereKey(array_values($ids))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sharedGroupId = $schedule?->shared_group_id ?? ($additionalIds !== [] ? (string) Str::uuid() : null);
            if ($classrooms->count() !== count($ids) || ($sharedGroupId !== null && ! $classrooms->every(self::canManage(...)))) {
                throw new ClassException('برای برنامهٔ مشترک فقط کلاس‌هایی را انتخاب کنید که اجازهٔ ویرایش آن‌ها را دارید.');
            }

            $data['mode'] ??= $schedule?->mode ?? $classroom->mode;
            $teacherIds = self::ids($data['teacher_ids'] ?? []);
            $saved = collect();
            foreach ($classrooms as $target) {
                $entry = $schedules->get($target->getKey()) ?? new ClassSchedule([
                    'tenant_id' => $target->tenant_id, 'classroom_id' => $target->getKey(),
                ]);
                $entry->shared_group_id = $sharedGroupId;
                try {
                    $planned = $this->prepareSchedule($entry, $target, $data, $teacherIds);
                    if ($sharedGroupId === null) {
                        $this->checkClashes($planned, $target, $teacherIds, $this->locationOf($entry, $target), exceptScheduleId: $entry->getKey());
                    }

                    if ($entry->mode->meetsInPerson()) {
                        $entry->online_room_id = null;
                    } elseif (array_key_exists('online_choice', $data)) {
                        $entry->online_room_id = $this->onlineRooms->assign($target, $data, $entry->onlineRoom);
                    }
                    $entry->save();
                    $entry->teachers()->sync($teacherIds);
                    $saved->put($target->getKey(), ['schedule' => $entry, 'slots' => $this->syncSessions($entry, $target, $planned)]);
                } catch (ClassException $exception) {
                    throw $sharedGroupId === null ? $exception : new ClassException('«'.$target->title.'» — '.$exception->getMessage());
                }
            }

            if ($sharedGroupId !== null) {
                // Check the resulting timetable while the transaction can still roll back every class.
                foreach ($classrooms as $target) {
                    ['schedule' => $entry, 'slots' => $slots] = $saved->get($target->getKey());
                    try {
                        $this->checkClashes($slots, $target, $teacherIds, $this->locationOf($entry, $target), sharedGroupId: $sharedGroupId, exceptSessionIds: $slots->keys()->all());
                    } catch (ClassException $exception) {
                        throw new ClassException('«'.$target->title.'» — '.$exception->getMessage());
                    }
                }
            }

            return $saved->get($classroom->getKey())['schedule'];
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $teacherIds
     * @return Collection<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function prepareSchedule(ClassSchedule $schedule, Classroom $classroom, array $data, array $teacherIds): Collection
    {
        $mode = self::mode($data['mode']);
        $schedule->fill([
            'subject_id' => $data['subject_id'] ?? null,
            'teaching_plan_id' => $data['teaching_plan_id'] ?? null,
            'frequency' => $data['frequency'],
            'interval' => (int) ($data['interval'] ?? 1),
            'weekdays' => array_values(array_map(fn (mixed $day): int => $day instanceof Weekday ? $day->value : (int) $day, $data['weekdays'] ?? [])),
            'month_day' => $data['month_day'] ?? null,
            'month_week' => $data['month_week'] ?? null,
            'starts_on' => $data['starts_on'],
            'ends_on' => ($data['frequency'] instanceof Frequency ? $data['frequency'] : Frequency::from($data['frequency'])) === Frequency::Once ? $data['starts_on'] : $data['ends_on'],
            'start_time' => self::time($data['start_time']),
            'end_time' => self::time($data['end_time']),
            'mode' => $mode,
            'location' => $mode->meetsInPerson() && filled($data['location'] ?? null) ? trim($data['location']) : null,
        ]);

        $this->checkSchedule($schedule, $classroom);
        if ($schedule->shared_group_id !== null && $schedule->subject_id !== null
            && ! array_key_exists($schedule->subject_id, $this->subjectOptions($classroom, $schedule->getOriginal('subject_id')))) {
            throw new ClassException('این درس برای کلاس قابل انتخاب نیست.');
        }
        $this->checkTeachers($classroom, $teacherIds);
        $planned = $this->planned($schedule, $classroom);

        if ($planned->count() > self::MAX_SESSIONS) {
            throw new ClassException('این برنامه بیش از '.self::MAX_SESSIONS.' جلسه می‌سازد؛ بازه را کوتاه‌تر کنید.');
        }

        return $planned;
    }

    /**
     * Removes the schedules and their untouched future sessions; past and
     * changed ones stay without a schedule.
     */
    public function deleteSchedule(ClassSchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            abort_if($schedule->shared_group_id !== null && Tenant::current()?->getKey() !== $schedule->tenant_id, 403);
            $schedules = $schedule->groupSchedules()->with('classroom')->orderBy('id')->lockForUpdate()->get();
            abort_unless($schedules->contains('id', $schedule->getKey()), 404);
            abort_unless($schedule->shared_group_id === null || $schedules->every(fn (ClassSchedule $entry): bool => self::canManage($entry->classroom)), 403);

            foreach ($schedules as $entry) {
                $this->sessionsOf($entry)->upcoming()->with('teachers')->get()
                    ->filter(fn (ClassSession $session): bool => $session->isUntouched())
                    ->each->delete();
                $entry->delete();
            }
        });
    }

    public static function canManage(Classroom $classroom): bool
    {
        return Tenant::current()?->getKey() === $classroom->tenant_id
            && Gate::allows('view', $classroom)
            && Gate::allows('update', $classroom);
    }

    /**
     * Builds missing sessions on every date, preserving existing past sessions.
     * Saving a schedule checks clashes in the save transaction.
     */
    public function sync(ClassSchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            $entry = ClassSchedule::withoutTenantScope()->lockForUpdate()->find($schedule->getKey());
            if ($entry === null) {
                return;
            }

            $classroom = Classroom::withoutTenantScope()->findOrFail($entry->classroom_id);
            $this->syncSessions($entry, $classroom, $this->planned($entry, $classroom));
        });
    }

    /**
     * @param  Collection<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $planned
     * @return Collection<int, array{start: CarbonImmutable, end: CarbonImmutable}> The written slots by session ID.
     */
    private function syncSessions(ClassSchedule $schedule, Classroom $classroom, Collection $planned): Collection
    {
        $planned = $planned->keyBy(fn (array $slot): string => $slot['start']->toDateString());
        $mode = $schedule->mode ?? $classroom->mode;
        $location = $this->locationOf($schedule, $classroom);
        $teacherIds = $schedule->teachers()->pluck('users.id')->all();
        $synced = collect();

        foreach ($this->sessionsOf($schedule)->with('teachers')->get() as $session) {
            $key = ($session->original_starts_at ?? $session->starts_at)->toDateString();

            if ($session->starts_at->lessThanOrEqualTo(now())) {
                $planned->forget($key);

                continue;
            }

            if (! $planned->has($key)) {
                if ($session->isUntouched() || $session->status === SessionStatus::Cancelled) {
                    $session->delete();
                }

                continue;
            }

            if ($session->isUntouched()) {
                $session->update([
                    'starts_at' => $planned[$key]['start'],
                    'ends_at' => $planned[$key]['end'],
                    'subject_id' => $schedule->subject_id,
                    'mode' => $mode,
                    'online_room_id' => $schedule->online_room_id,
                    'location' => $location,
                ]);
                $session->teachers()->sync($teacherIds);
                $synced->put($session->getKey(), $planned[$key]);
            }

            $planned->forget($key);
        }

        foreach ($planned as $slot) {
            $session = ClassSession::query()->create([
                'tenant_id' => $schedule->tenant_id,
                'classroom_id' => $schedule->classroom_id,
                'schedule_id' => $schedule->getKey(),
                'subject_id' => $schedule->subject_id,
                'starts_at' => $slot['start'],
                'ends_at' => $slot['end'],
                'mode' => $mode,
                'online_room_id' => $schedule->online_room_id,
                'location' => $location,
                'kind' => SessionKind::Regular,
                'status' => SessionStatus::Scheduled,
            ]);
            $session->teachers()->attach($teacherIds);
            $synced->put($session->getKey(), $slot);
        }

        return $synced;
    }

    /**
     * Rebuilds the schedules a holiday touches, in its tenant or (the
     * primary tenant's) in every tenant.
     */
    public function holidayChanged(Holiday $holiday): void
    {
        $dates = array_filter([
            $holiday->starts_on, $holiday->ends_on,
            $holiday->getOriginal('starts_on'), $holiday->getOriginal('ends_on'),
        ]);
        $from = min(array_map(fn (mixed $date): string => CarbonImmutable::parse($date)->toDateString(), $dates));
        $to = max(array_map(fn (mixed $date): string => CarbonImmutable::parse($date)->toDateString(), $dates));

        if ($to < today()->toDateString()) {
            return;
        }

        ClassSchedule::withoutTenantScope()
            ->when(! $holiday->isOrganizationWide(), fn (Builder $query) => $query->where('tenant_id', $holiday->tenant_id))
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('ends_on', '>=', max($from, today()->toDateString()))
            ->get()
            ->each(fn (ClassSchedule $schedule) => $this->sync($schedule));
    }

    /**
     * Individually dated exam sessions, optionally shared with other classes.
     * A clash in any class rolls back the entire submission.
     *
     * @param  list<array<string, mixed>>  $sessions
     * @param  list<int|string>|null  $additionalClassroomIds
     *
     * @throws ClassException
     */
    public function addExamSessions(Classroom $classroom, array $sessions, ?array $additionalClassroomIds = null): void
    {
        $this->addManualSessions($classroom, SessionKind::Exam, $sessions, $additionalClassroomIds);
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     * @param  list<int|string>|null  $additionalClassroomIds
     * @return list<ClassSession> The new sessions for the originating class.
     */
    private function addManualSessions(Classroom $classroom, SessionKind $kind, array $sessions, ?array $additionalClassroomIds): array
    {
        return DB::transaction(function () use ($classroom, $kind, $sessions, $additionalClassroomIds): array {
            $shared = $additionalClassroomIds !== null;
            $otherIds = array_diff(self::ids($additionalClassroomIds), [$classroom->getKey()]);
            if ($shared && $otherIds === []) {
                throw new ClassException('حداقل یک کلاس دیگر انتخاب کنید.');
            }

            $ids = [$classroom->getKey(), ...$otherIds];
            $classrooms = Classroom::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($shared && ($classrooms->count() !== count($ids) || ! $classrooms->every(self::canManage(...)))) {
                throw new ClassException('برای جلسهٔ مشترک فقط کلاس‌هایی را انتخاب کنید که اجازهٔ ویرایش آن‌ها را دارید.');
            }
            $source = $classrooms->findOrFail($classroom->getKey());
            $created = [];

            foreach ($sessions as $session) {
                if ($kind === SessionKind::Exam) {
                    $this->checkExamSubject($session['subject_id'] ?? null);
                }
                $session['mode'] ??= $source->mode;
                $groupId = $shared ? (string) Str::uuid() : null;
                foreach ($classrooms as $target) {
                    try {
                        $entry = $this->createManualSession($target, $kind, $session, $groupId);
                    } catch (ClassException $exception) {
                        throw $shared ? new ClassException('«'.$target->title.'» — '.$exception->getMessage()) : $exception;
                    }
                    if ($target->is($source)) {
                        $created[] = $entry;
                    }
                }
            }

            return $created;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ClassException
     */
    public function updateExamSession(Classroom $classroom, ClassSession $session, array $data): void
    {
        DB::transaction(function () use ($classroom, $session, $data): void {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->getKey());
            $session = $classroom->sessions()->where('kind', SessionKind::Exam)->lockForUpdate()->findOrFail($session->getKey());
            if ($session->status === SessionStatus::Cancelled) {
                throw new ClassException('برای ویرایش، ابتدا جلسهٔ لغوشده را بازگردانید.');
            }

            $subjectId = $data['subject_id'] ?? null;
            $this->checkExamSubject($subjectId);
            $mode = self::mode($data['mode'] ?? $session->mode ?? $classroom->mode);
            $location = $this->sessionLocation($classroom, $mode, $data['location'] ?? null);
            $start = $session->starts_at->toImmutable();
            $end = $session->ends_at->toImmutable();
            if (array_key_exists('date', $data)) {
                [$start, $end] = self::interval(
                    $data['date'],
                    $data['start_time'] === $start->format('H:i') ? $start->format('H:i:s') : $data['start_time'],
                    $data['end_time'] === $end->format('H:i') ? $end->format('H:i:s') : $data['end_time'],
                );
            }
            $startChanged = $start->ne($session->starts_at);
            $timeChanged = $startChanged || $end->ne($session->ends_at);
            if ($timeChanged && ($session->status !== SessionStatus::Scheduled || $session->starts_at->lte(now()) || $start->lte(now()))) {
                throw new ClassException('تغییر زمان فقط برای جلسه‌ای ممکن است که هنوز شروع نشده باشد و زمان تازه هم در آینده باشد.');
            }

            $current = $session->teachers()->get()->mapWithKeys(fn (User $teacher): array => [
                $teacher->getKey() => $teacher->pivot->substitute_id ?? $teacher->getKey(),
            ])->all();
            $invigilatorIds = isset($data['teacher_ids']) ? self::ids($data['teacher_ids']) : array_keys($current);
            $added = array_values(array_diff($invigilatorIds, array_keys($current)));
            $this->checkInvigilators($added);
            $actualIds = array_map(fn (int $id): int => $current[$id] ?? $id, $invigilatorIds);
            if (count($actualIds) !== count(array_unique($actualIds))) {
                throw new ClassException('هر نفر فقط یک بار می‌تواند مراقب جلسه باشد.');
            }

            $staffChanged = $added !== [] || array_diff(array_keys($current), $invigilatorIds) !== [];
            if ($timeChanged || $location !== $session->location || $staffChanged) {
                $this->checkClashes(collect([['start' => $start, 'end' => $end]]), $classroom, $actualIds, $location, exceptSession: $session);
            }

            $session->fill([
                'subject_id' => $subjectId,
                'starts_at' => $start,
                'ends_at' => $end,
                'mode' => $mode,
                'location' => $location,
                'note' => $data['note'] ?? null,
                'title' => array_key_exists('title', $data) ? (filled($data['title']) ? trim($data['title']) : null) : $session->title,
            ]);
            if ($session->isDirty() || $staffChanged) {
                $session->update([
                    'original_starts_at' => $session->original_starts_at ?? ($startChanged ? $session->getOriginal('starts_at') : null),
                    'is_modified' => true,
                    ...self::changedNow(),
                ]);
                if ($staffChanged) {
                    $session->teachers()->sync($invigilatorIds);
                }
            }
        });
    }

    /**
     * A non-instructional session added by hand.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int|string>|null  $additionalClassroomIds
     *
     * @throws ClassException
     */
    public function addSession(Classroom $classroom, array $data, ?array $additionalClassroomIds = null): ClassSession
    {
        return $this->addManualSessions($classroom, SessionKind::NonInstructional, [$data], $additionalClassroomIds)[0];
    }

    /** @param array<string, mixed> $data */
    private function createManualSession(Classroom $classroom, SessionKind $kind, array $data, ?string $sharedSessionGroupId): ClassSession
    {
        [$start, $end] = self::interval($data['date'], $data['start_time'], $data['end_time']);
        $teacherIds = self::ids($data['teacher_ids'] ?? []);
        if ($kind === SessionKind::Exam) {
            $this->checkInvigilators($teacherIds);
        } else {
            $this->checkTeachers($classroom, $teacherIds);
        }
        $mode = self::mode($data['mode'] ?? $classroom->mode);
        $location = $this->sessionLocation($classroom, $mode, $data['location'] ?? null);

        $this->checkClashes(collect([['start' => $start, 'end' => $end]]), $classroom, $teacherIds, $location, sharedSessionGroupId: $sharedSessionGroupId);

        $roomId = $kind === SessionKind::NonInstructional && $mode->meetsOnline()
            ? $this->onlineRooms->assign($classroom, $data)
            : null;
        $session = ClassSession::query()->create([
            'tenant_id' => $classroom->tenant_id,
            'classroom_id' => $classroom->getKey(),
            'shared_group_id' => $sharedSessionGroupId,
            'subject_id' => $kind === SessionKind::Exam ? ($data['subject_id'] ?? null) : null,
            'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
            'starts_at' => $start,
            'ends_at' => $end,
            'mode' => $mode,
            'online_room_id' => $roomId,
            'location' => $location,
            'kind' => $kind,
            'status' => SessionStatus::Scheduled,
            'note' => $data['note'] ?? null,
        ]);
        $session->teachers()->attach($teacherIds);

        return $session;
    }

    /** @param array<string, mixed> $data */
    public function updateDetails(ClassSession $session, array $data): void
    {
        DB::transaction(function () use ($session, $data): void {
            $mode = self::mode($data['mode'] ?? $session->deliveryMode());
            $session->fill([
                'subject_id' => $session->kind === SessionKind::NonInstructional ? null : ($data['subject_id'] ?? null),
                'mode' => $mode,
                'location' => $mode->meetsInPerson() && filled($data['location'] ?? null) ? trim($data['location']) : null,
                'note' => $data['note'] ?? null,
                'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
            ]);

            if (in_array($session->kind, [SessionKind::Regular, SessionKind::NonInstructional], true)) {
                if ($mode->meetsInPerson()) {
                    $session->online_room_id = null;
                } elseif (array_key_exists('online_choice', $data)) {
                    $session->online_room_id = $this->onlineRooms->assign($session->classroom, $data, $session->onlineRoom);
                }
            }

            if (! $session->isDirty()) {
                return;
            }

            if ($session->isDirty(['mode', 'location']) && $session->status === SessionStatus::Scheduled && ! $session->hasStarted()) {
                $this->checkClashes(
                    collect([['start' => $session->starts_at->toImmutable(), 'end' => $session->ends_at->toImmutable()]]),
                    $session->classroom,
                    [],
                    $session->physicalLocation(),
                    exceptSession: $session,
                );
            }

            $session->fill(['is_modified' => true, ...self::changedNow()])->save();
            if ($session->wasChanged('online_room_id')) {
                $session->unsetRelation('onlineRoom');
            }
        });
    }

    /**
     * @throws ClassException
     */
    public function move(ClassSession $session, mixed $date, mixed $startTime, mixed $endTime, ?string $location): ClassSession
    {
        if ($session->hasStarted() || $session->status !== SessionStatus::Scheduled) {
            throw new ClassException('فقط جلسه‌ای که هنوز شروع نشده و لغو نشده جابه‌جا می‌شود.');
        }

        [$start, $end] = self::interval($date, $startTime, $endTime);

        if ($start->isPast()) {
            throw new ClassException('زمان تازه گذشته است.');
        }

        $location = $this->sessionLocation($session->classroom, $session->deliveryMode(), $location);
        $this->checkClashes(collect([['start' => $start, 'end' => $end]]), $session->classroom, $session->actualTeacherIds(), $location, exceptSession: $session);

        $session->update([
            'original_starts_at' => $session->original_starts_at ?? $session->starts_at,
            'starts_at' => $start,
            'ends_at' => $end,
            'location' => $location,
            'is_modified' => true,
            ...self::changedNow(),
        ]);

        return $session;
    }

    /**
     * @throws ClassException
     */
    public function cancel(ClassSession $session, string $reason): ClassSession
    {
        if ($session->status !== SessionStatus::Scheduled) {
            throw new ClassException('این جلسه برنامه‌ریزی‌شده نیست.');
        }

        $session->update(['status' => SessionStatus::Cancelled, 'cancel_reason' => $reason, 'is_modified' => true, ...self::changedNow()]);

        return $session;
    }

    /**
     * @throws ClassException
     */
    public function restore(ClassSession $session): ClassSession
    {
        if ($session->status !== SessionStatus::Cancelled) {
            throw new ClassException('این جلسه لغو نشده است.');
        }

        $this->checkClashes(collect([['start' => $session->starts_at->toImmutable(), 'end' => $session->ends_at->toImmutable()]]), $session->classroom, $session->actualTeacherIds(), $session->physicalLocation(), exceptSession: $session);
        $session->update(['status' => SessionStatus::Scheduled, 'cancel_reason' => null, ...self::changedNow()]);

        return $session;
    }

    /**
     * Deletes a session that hasn't been held. Its schedule remembers the
     * day, or rebuilding would bring the session back (ADR 0066).
     *
     * @throws ClassException
     */
    public function deleteSession(ClassSession $session): void
    {
        if (! $session->canBeDeleted()) {
            throw new ClassException('جلسه‌ای که برگزار شده، در حال برگزاری است یا مطالبی برای آن ثبت شده حذف نمی‌شود.');
        }

        DB::transaction(function () use ($session): void {
            $schedule = ClassSchedule::withoutTenantScope()->lockForUpdate()->find($session->schedule_id);

            if ($schedule !== null) {
                $day = ($session->original_starts_at ?? $session->starts_at)->toDateString();
                $schedule->update(['skipped_dates' => array_values(array_unique([...($schedule->skipped_dates ?? []), $day]))]);
            }

            $session->delete();
        });
    }

    /**
     * The session's own teachers, each with an optional substitute who
     * teaches instead of them (ADR 0068). A new teacher must be a member of
     * the class who isn't an attendee; a substitute anyone in the tenant.
     * Changing who teaches keeps the schedule from rebuilding the session.
     *
     * @param  list<array{teacher_id: mixed, substitute_id?: mixed}>  $rows
     *
     * @throws ClassException
     */
    public function setTeachers(ClassSession $session, array $rows): ClassSession
    {
        $current = $session->teachers()->pluck('users.id')->all();
        $before = $session->load('teachers')->actualTeacherIds();
        $rows = collect($rows)
            ->filter(fn (array $row): bool => filled($row['teacher_id'] ?? null))
            ->map(fn (array $row): array => [
                'teacher_id' => (int) $row['teacher_id'],
                'substitute_id' => filled($row['substitute_id'] ?? null) && (int) $row['substitute_id'] !== (int) $row['teacher_id'] ? (int) $row['substitute_id'] : null,
            ])
            ->values();
        $teacherIds = $rows->pluck('teacher_id')->all();
        $actual = $rows->map(fn (array $row): int => $row['substitute_id'] ?? $row['teacher_id']);

        if (count($teacherIds) !== count(array_unique($teacherIds)) || $actual->count() !== $actual->unique()->count()) {
            throw new ClassException('هر نفر فقط یک بار در فهرست مدرس‌های جلسه می‌آید.');
        }

        $this->checkTeachers($session->classroom, array_values(array_diff($teacherIds, $current)));

        $substituteIds = $rows->pluck('substitute_id')->filter()->unique()->values();
        if ($substituteIds->isNotEmpty()) {
            /** @var Tenant $tenant */
            $tenant = Tenant::query()->findOrFail($session->tenant_id);

            if (User::query()->inTenant($tenant)->whereKey($substituteIds)->count() !== $substituteIds->count()) {
                throw new ClassException('مدرس جایگزین باید عضو همین '.config('madreseyeto.tenant_label').' باشد.');
            }
        }

        if ($session->status === SessionStatus::Scheduled) {
            $this->checkClashes(collect([['start' => $session->starts_at->toImmutable(), 'end' => $session->ends_at->toImmutable()]]), null, array_values(array_diff($actual->all(), $before)), null, exceptSession: $session);
        }

        DB::transaction(function () use ($session, $rows, $teacherIds, $current): void {
            $session->teachers()->detach();
            foreach ($rows as $row) {
                $session->teachers()->attach($row['teacher_id'], ['substitute_id' => $row['substitute_id']]);
            }

            $session->update([
                ...(array_diff($teacherIds, $current) !== [] || array_diff($current, $teacherIds) !== [] ? ['is_modified' => true] : []),
                ...self::changedNow(),
            ]);
        });

        return $session->unsetRelation('teachers')->unsetRelation('substitutes');
    }

    /**
     * Who teaches instead of one of the session's teachers; null takes it back.
     *
     * @throws ClassException
     */
    public function setSubstitute(ClassSession $session, int $teacherId, ?int $substituteId): ClassSession
    {
        $rows = $session->teachers()->get()->map(fn (User $teacher): array => [
            'teacher_id' => $teacher->getKey(),
            'substitute_id' => $teacher->getKey() === $teacherId ? $substituteId : $teacher->pivot->substitute_id,
        ]);

        if (! $rows->contains('teacher_id', $teacherId)) {
            throw new ClassException('این مدرس در این جلسه نیست.');
        }

        return $this->setTeachers($session, $rows->all());
    }

    /**
     * Current members of the class who are not attendees (teachers,
     * supervisors, …): who may teach its sessions.
     *
     * @return array<int, string>
     */
    public function teacherOptions(Classroom $classroom): array
    {
        return ClassMember::withoutTenantScope()
            ->where('classroom_id', $classroom->getKey())
            ->current()
            ->whereHas('classRole', fn (Builder $role) => $role->where('is_attendee', false))
            ->with(['user', 'classRole'])
            ->get()
            ->unique('user_id')
            ->mapWithKeys(fn (ClassMember $member): array => [$member->user_id => $member->user->name.' ('.$member->classRole->title.')'])
            ->all();
    }

    /**
     * @param  list<int|string>  $additionalClassroomIds
     * @return array<int, string>
     */
    public function sharedTeacherOptions(Classroom $classroom, array $additionalClassroomIds): array
    {
        $options = $this->teacherOptions($classroom);
        if ($additionalClassroomIds === [] || $options === []) {
            return $options;
        }

        $others = Classroom::query()->whereKey(self::ids($additionalClassroomIds))->whereKeyNot($classroom->getKey())
            ->get()->filter(self::canManage(...));
        foreach ($others as $other) {
            $options = array_intersect_key($options, $this->teacherOptions($other));
        }

        return $options;
    }

    /**
     * @param  list<int|string>|null  $selected
     * @return array<int, string>
     */
    public function invigilatorOptions(string $search = '', ?array $selected = null): array
    {
        $query = $this->invigilators();

        if ($selected !== null) {
            $query->whereKey($selected);
        } else {
            $query->whereLike('name', '%'.trim($search).'%')->orderBy('name')->orderBy('id')->limit(50);
        }

        return $query->get(['id', 'name', 'national_code'])
            ->mapWithKeys(fn (User $user): array => [
                $user->getKey() => $user->name.(filled($user->national_code) ? ' ('.$user->national_code.')' : ''),
            ])->all();
    }

    /** @return Builder<User> */
    private function invigilators(): Builder
    {
        return app()->bound(EmployeeDirectory::class)
            ? app(EmployeeDirectory::class)->users()
            : User::query()->whereRaw('1 = 0');
    }

    /** @param list<int> $ids */
    private function checkInvigilators(array $ids): void
    {
        if ($ids !== [] && $this->invigilators()->whereKey($ids)->count() !== count($ids)) {
            throw new ClassException('مراقب باید از فهرست کارکنان انتخاب شود.');
        }
    }

    private function checkExamSubject(int|string|null $subjectId): void
    {
        if (filled($subjectId) && ! Subject::definedSubjects()->whereKey($subjectId)->exists()) {
            throw new ClassException('درس انتخاب‌شده پیدا نشد.');
        }
    }

    private static function mode(mixed $mode): ClassMode
    {
        $resolved = $mode instanceof ClassMode ? $mode : (is_string($mode) ? ClassMode::tryFrom($mode) : null);

        return $resolved ?? throw new ClassException('روش برگزاری معتبر نیست.');
    }

    private function sessionLocation(?Classroom $classroom, ClassMode $mode, ?string $location): ?string
    {
        return $mode->meetsInPerson() ? (filled($location) ? trim($location) : $classroom?->location) : null;
    }

    /**
     * The schedule's meetings on all dates, without holidays and the days whose
     * session was deleted by hand.
     *
     * @return Collection<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function planned(ClassSchedule $schedule, Classroom $classroom): Collection
    {
        $dates = $this->recurrence->dates($schedule);

        if ($dates === []) {
            return collect();
        }

        $holidays = Holiday::applyingIn(Tenant::query()->findOrFail($classroom->tenant_id))
            ->whereDate('starts_on', '<=', end($dates))
            ->whereDate('ends_on', '>=', $dates[0])
            ->get();

        return collect($dates)
            ->reject(fn (CarbonImmutable $date): bool => in_array($date->toDateString(), $schedule->skipped_dates ?? [], true))
            ->reject(fn (CarbonImmutable $date): bool => $holidays->contains(fn (Holiday $holiday): bool => $date->betweenIncluded($holiday->starts_on, $holiday->ends_on)))
            ->map(fn (CarbonImmutable $date): array => [
                'start' => $date->setTimeFromTimeString($schedule->start_time),
                'end' => $date->setTimeFromTimeString($schedule->end_time),
            ])
            ->values();
    }

    /**
     * @throws ClassException
     */
    private function checkSchedule(ClassSchedule $schedule, Classroom $classroom): void
    {
        if ($schedule->end_time <= $schedule->start_time) {
            throw new ClassException('ساعت پایان باید بعد از ساعت شروع باشد.');
        }

        if ($schedule->ends_on->lessThan($schedule->starts_on)) {
            throw new ClassException('تاریخ پایان برنامه پیش از تاریخ شروع آن است.');
        }

        if (($classroom->starts_on && $schedule->starts_on->lessThan($classroom->starts_on))
            || ($classroom->ends_on && $schedule->ends_on->greaterThan($classroom->ends_on))) {
            throw new ClassException('برنامه باید در بازه‌ی تاریخ کلاس باشد.');
        }

        $needsWeekdays = $schedule->frequency === Frequency::Weekly
            || ($schedule->frequency === Frequency::Monthly && $schedule->month_week !== null);
        if ($needsWeekdays && $schedule->weekdays === []) {
            throw new ClassException('روز هفته را انتخاب کنید.');
        }

        if ($schedule->frequency === Frequency::Monthly && $schedule->month_week === null && $schedule->month_day === null) {
            throw new ClassException('روز ماه را انتخاب کنید.');
        }

        if ($schedule->teaching_plan_id !== null && ! TeachingPlan::definedPlans()->whereKey($schedule->teaching_plan_id)->exists()) {
            throw new ClassException('طرح درس پیدا نشد.');
        }
    }

    /**
     * @param  list<int>  $teacherIds
     *
     * @throws ClassException
     */
    private function checkTeachers(Classroom $classroom, array $teacherIds): void
    {
        if ($teacherIds !== [] && array_diff($teacherIds, array_keys($this->teacherOptions($classroom))) !== []) {
            throw new ClassException('مدرس باید عضو کلاس (غیر از شرکت‌کنندگان) باشد.');
        }
    }

    /**
     * Refuses meetings that overlap a session of the same class, of one of
     * the teachers (in any tenant, as who actually teaches it) or in the
     * same place of the tenant.
     *
     * @param  Collection<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $slots
     * @param  list<int>  $teacherIds
     * @param  list<int>  $exceptSessionIds
     *
     * @throws ClassException
     */
    private function checkClashes(
        Collection $slots,
        ?Classroom $classroom,
        array $teacherIds,
        ?string $location,
        ?int $exceptScheduleId = null,
        ?ClassSession $exceptSession = null,
        ?string $sharedGroupId = null,
        array $exceptSessionIds = [],
        ?string $sharedSessionGroupId = null,
    ): void {
        if ($slots->isEmpty()) {
            return;
        }

        $sharedGroupId ??= $exceptSession?->schedule?->shared_group_id;
        $sharedSessionGroupId ??= $exceptSession?->shared_group_id;
        $tenantId = $classroom?->tenant_id ?? $exceptSession?->tenant_id;
        $classroomId = $classroom?->getKey() ?? $exceptSession?->classroom_id;
        $sharedScheduleIds = $sharedGroupId === null ? [] : ClassSchedule::withoutTenantScope()
            ->where('tenant_id', $tenantId)->where('shared_group_id', $sharedGroupId)->pluck('id')->all();

        $others = ClassSession::withoutTenantScope()
            ->takingPlace()
            ->where('starts_at', '<', $slots->max('end'))
            ->where('ends_at', '>', $slots->min('start'))
            ->when($exceptScheduleId, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('schedule_id')->orWhere('schedule_id', '!=', $exceptScheduleId)))
            ->when($exceptSession, fn (Builder $query) => $query->whereKeyNot($exceptSession->getKey()))
            ->when($exceptSessionIds !== [], fn (Builder $query) => $query->whereKeyNot($exceptSessionIds))
            ->where(fn (Builder $query) => $query
                ->when($classroom, fn (Builder $query) => $query->orWhere('classroom_id', $classroom->getKey()))
                ->when($teacherIds !== [], fn (Builder $query) => $query->orWhereExists(fn (QueryBuilder $row) => $row
                    ->from(ClassSession::TEACHERS_TABLE)
                    ->whereColumn(ClassSession::TEACHERS_TABLE.'.session_id', 'class_sessions.id')
                    ->whereIn(DB::raw('coalesce(substitute_id, teacher_id)'), $teacherIds)))
                ->when($classroom && filled($location), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                    ->where('tenant_id', $classroom->tenant_id)
                    ->where(fn (Builder $query) => $query->whereNull('mode')->orWhere('mode', '!=', ClassMode::Online))
                    ->whereRaw('lower(location) = ?', [mb_strtolower($location)]))))
            ->with(['classroom' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)->with('tenant'), 'teachers'])
            ->get();

        foreach ($slots as $slot) {
            $clash = $others->first(function (ClassSession $other) use ($slot, $classroomId, $tenantId, $sharedScheduleIds, $sharedSessionGroupId): bool {
                $sharesSession = $sharedSessionGroupId !== null && $other->tenant_id === $tenantId && $other->shared_group_id === $sharedSessionGroupId;
                if ($other->classroom_id !== $classroomId && ($sharesSession || in_array($other->schedule_id, $sharedScheduleIds, true))
                    && $other->starts_at->eq($slot['start']) && $other->ends_at->eq($slot['end'])) {
                    return false;
                }

                return $other->starts_at->lessThan($slot['end']) && $other->ends_at->greaterThan($slot['start']);
            });

            if ($clash === null) {
                continue;
            }

            $busyTeacherId = array_values(array_intersect($teacherIds, $clash->actualTeacherIds()))[0] ?? null;
            $reason = match (true) {
                $classroom !== null && $clash->classroom_id === $classroom->getKey() => 'همین کلاس جلسه‌ی دیگری دارد',
                $busyTeacherId !== null => 'مدرس «'.User::query()->find($busyTeacherId)?->name.'» در «'.$this->classTitle($clash, $classroom).'» است',
                default => 'مکان در اختیار «'.$this->classTitle($clash, $classroom).'» است',
            };

            throw new ClassException("تداخل در {$this->moment($slot['start'])}: {$reason}.");
        }
    }

    /**
     * The clashing session's class, with its tenant when it is another one.
     */
    private function classTitle(ClassSession $clash, ?Classroom $classroom): string
    {
        $other = $clash->classroom;
        if ($other === null) {
            return 'جلسه‌ی آزاد «'.$clash->title.'»';
        }

        return $other->title.($other->tenant_id !== $classroom?->tenant_id ? ' - '.$other->tenant->name : '');
    }

    /**
     * @return Builder<ClassSession>
     */
    private function sessionsOf(ClassSchedule $schedule): Builder
    {
        return ClassSession::withoutTenantScope()->where('schedule_id', $schedule->getKey());
    }

    private function locationOf(ClassSchedule $schedule, Classroom $classroom): ?string
    {
        return $this->sessionLocation($classroom, $schedule->mode ?? $classroom->mode, $schedule->location);
    }

    private function moment(CarbonInterface $moment): string
    {
        return CalendarUtils::strftime('Y/m/d', $moment->toMutable()).' ساعت '.$moment->format('H:i');
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     *
     * @throws ClassException
     */
    private static function interval(mixed $date, mixed $startTime, mixed $endTime): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $start = $day->setTimeFromTimeString(self::time($startTime));
        $end = $day->setTimeFromTimeString(self::time($endTime));

        if ($end->lessThanOrEqualTo($start)) {
            throw new ClassException('ساعت پایان باید بعد از ساعت شروع باشد.');
        }

        return [$start, $end];
    }

    /**
     * Ids picked in a form, without blanks and repeats.
     *
     * @return list<int>
     */
    private static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $ids, 'filled'))));
    }

    /**
     * «8:00», «08:00» or «08:00:00» as «08:00:00».
     */
    private static function time(mixed $time): string
    {
        return CarbonImmutable::parse((string) $time)->format('H:i:s');
    }

    /**
     * Who changed the session's time, status or teachers, and when; only the
     * last one is kept (ADR 0072).
     *
     * @return array{changed_by_id: int|string|null, changed_at: Carbon}
     */
    private static function changedNow(): array
    {
        return ['changed_by_id' => auth()->id(), 'changed_at' => now()];
    }
}
