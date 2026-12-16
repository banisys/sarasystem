<?php

namespace Modules\Class\Services;

use App\Authorization\DefaultRoles;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\Weekday;
use Modules\Class\Models\Attendance;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\Holiday;
use Modules\Class\Models\HomeworkSubmission;
use Modules\Class\Models\Subject;
use Modules\Class\Services\Online\OnlineRooms;
use Nwidart\Modules\Facades\Module;

/**
 * A person's classes and academic calendar in the user panel (ADR 0026,
 * ADR 0111, ADR 0117), with the free sessions they are in (ADR 0216).
 */
class MyClasses
{
    public const VIEWS = ['day', 'week', 'month'];

    /**
     * @return Builder<ClassSession>
     */
    public function sessions(User $user): Builder
    {
        return ClassSession::query()->where(fn (Builder $query) => $query
            ->whereIn('classroom_id', ClassMember::query()->select('classroom_id')->where('user_id', $user->getKey()))
            ->orWhere(fn (Builder $query) => $query->withTeacher($user))
            ->orWhere(fn (Builder $query) => $query->withParticipant($user)));
    }

    public function hasAny(User $user, bool $includeGuestInvitations = true): bool
    {
        return ClassMember::query()->where('user_id', $user->getKey())->exists()
            || ClassSession::query()->withTeacher($user)->exists()
            || ClassSession::query()->withParticipant($user)->exists()
            || ($includeGuestInvitations && $this->guestInvitations($user)->exists());
    }

    public function canBrowseMemberships(User $user): bool
    {
        if ($user->hasRole(DefaultRoles::LEARNER)) {
            return false;
        }

        $roles = ClassMember::query()->whereBelongsTo($user)->activeToday()
            ->with('classRole:id,is_attendee')->distinct()->get(['class_role_id']);

        return $roles->isEmpty() || $roles->contains(fn (ClassMember $member): bool => ! $member->classRole->is_attendee);
    }

    /** @return Builder<Classroom> */
    public function memberClassrooms(User $user): Builder
    {
        return Classroom::query()
            ->whereHas('members', fn (Builder $query) => $query->activeToday()->whereBelongsTo($user));
    }

    /** @return array<string, mixed> */
    public function membershipDetails(User $user, int $classroomId): array
    {
        $classroom = $this->memberClassrooms($user)->with([
            'term:id,title',
            'members' => fn ($query) => $query->activeToday()->with(['user:id,name', 'classRole:id,title,is_attendee']),
        ])->findOrFail($classroomId);

        $canViewReports = Module::isEnabled('Exam') && $classroom->members->contains(
            fn (ClassMember $member): bool => $member->user_id === $user->id && ! $member->classRole->is_attendee,
        );
        $membersByUser = $classroom->members->groupBy('user_id');

        return [
            'title' => $classroom->title,
            'description' => $classroom->description,
            'my_roles' => $membersByUser->get($user->id)?->pluck('classRole.title')->unique()->join('، '),
            'teaching_subjects' => $this->assignedSubjects($user, $classroom)->pluck('title')->all(),
            'term' => $classroom->term?->title,
            'location' => $classroom->location,
            'code' => $classroom->code,
            'mode' => $classroom->mode->getLabel(),
            'capacity' => $classroom->capacity,
            'is_active' => $classroom->is_active,
            'starts_on' => $classroom->starts_on === null ? null : self::jalali($classroom->starts_on->toImmutable(), 'Y/m/d'),
            'ends_on' => $classroom->ends_on === null ? null : self::jalali($classroom->ends_on->toImmutable(), 'Y/m/d'),
            'members' => $membersByUser
                ->map(fn ($members): array => [
                    'id' => $members->first()->user_id,
                    'name' => $members->first()->user->name,
                    'roles' => $members->pluck('classRole.title')->unique()->join('، '),
                    'performance_url' => $canViewReports && $members->contains(fn (ClassMember $member): bool => $member->classRole->is_attendee)
                        ? route('my-classes.learner-performance', [$classroom->id, $members->first()->user_id])
                        : null,
                ])->sortBy('name', SORT_NATURAL)->values()->all(),
        ];
    }

    /** @return Builder<Subject> */
    public function assignedSubjects(User $user, Classroom $classroom): Builder
    {
        return Subject::definedSubjects()->whereIn('id', $classroom->schedules()
            ->whereHas('teachers', fn (Builder $teachers) => $teachers->whereKey($user->getKey()))
            ->select('subject_id'));
    }

    public function canSee(User $user, ClassSession $session): bool
    {
        return $this->sessions($user)->whereKey($session->getKey())->exists();
    }

    public function visibleSession(User $user, int $sessionId, bool $includeGuestInvitations): ClassSession
    {
        $session = $this->sessions($user)->find($sessionId);

        if ($session === null && $includeGuestInvitations) {
            return $this->guestInvitations($user)->findOrFail($sessionId);
        }

        abort_if($session === null, 404);

        return $session;
    }

    /** @return Builder<ClassSession> */
    private function guestInvitations(User $user): Builder
    {
        return ClassSession::withoutTenantScope()
            ->where('kind', SessionKind::Free)
            ->whereHas('participants', fn (Builder $people) => $people
                ->whereKey($user->getKey())
                ->where(ClassSession::PARTICIPANTS_TABLE.'.role', SessionParticipantRole::Guest));
    }

    /**
     * What the user is in the session: «مدرس» (teacher or substitute) or
     * their class roles there; whether attendance is taken for them.
     *
     * @return array{label: string, is_teacher: bool, is_attendee: bool}
     */
    public function roleIn(User $user, ClassSession $session): array
    {
        if ($session->isFree()) {
            $role = $session->participantRoleOf($user);

            return [
                'label' => $role?->getLabel() ?? '',
                'is_teacher' => $role === SessionParticipantRole::Host,
                'is_attendee' => $role?->attends() ?? false,
            ];
        }

        $isSubstitute = $session->teachers->contains(fn (User $teacher): bool => $teacher->pivot->substitute_id === $user->getKey());
        $isTeacher = $isSubstitute || $session->teachers->contains($user);
        $members = ClassMember::query()->where('classroom_id', $session->classroom_id)->where('user_id', $user->getKey())->with('classRole')->get();

        return [
            'label' => $isTeacher ? ($isSubstitute ? 'مدرس جایگزین' : 'مدرس') : $members->pluck('classRole.title')->join('، '),
            'is_teacher' => $isTeacher,
            'is_attendee' => $members->contains(fn (ClassMember $member): bool => $member->classRole->is_attendee),
        ];
    }

    /**
     * The days of the view around the date, each with its sessions and holiday.
     *
     * @return array{
     *     view: string, date: string, label: string, previous: string, next: string, today: string, leading_blanks: int,
     *     filters: array{classroom: ?int, subject: ?int, mode: ?string, subjects: list<array{value: int, label: string}>, modes: list<array{value: string, label: string}>},
     *     days: list<array<string, mixed>>
     * }
     */
    public function calendar(User $user, Tenant $tenant, string $view, CarbonImmutable $date, ?int $subjectId = null, ?ClassMode $mode = null, ?int $classroomId = null, bool $includeGuestInvitations = true): array
    {
        ['first' => $first, 'last' => $last, 'previous' => $previous, 'next' => $next, 'label' => $label] = SessionCalendar::period($view, $date);
        $label = $view === 'day' ? self::jalali($date, 'l Y/m/d') : $label;

        $branchSessions = ClassSession::query()
            ->where(fn (Builder $query) => $query
                ->attendedBy($user)
                ->orWhere(fn (Builder $query) => $query->taughtBy($user))
                ->orWhere(fn (Builder $query) => $query->withParticipant($user)));
        $subjects = Subject::definedSubjects()->whereIn('id', (clone $branchSessions)->select('subject_id'))->pluck('title', 'id');
        $subjectId = $subjectId !== null && $subjects->has($subjectId) ? $subjectId : null;

        $query = $branchSessions;
        if ($includeGuestInvitations) {
            $query = ClassSession::withoutTenantScope()->where(fn (Builder $sessions) => $sessions
                ->whereIn('class_sessions.id', $branchSessions->select('class_sessions.id'))
                ->orWhereIn('class_sessions.id', $this->guestInvitations($user)->select('class_sessions.id')));
        }

        $sessions = $query
            ->whereBetween('starts_at', [$first->startOfDay(), $last->endOfDay()])
            ->when($classroomId !== null, fn (Builder $query) => $query->where('classroom_id', $classroomId))
            ->when($subjectId !== null, fn (Builder $query) => $query->where('subject_id', $subjectId))
            ->with(['classroom.onlineRoomTimeline.server', 'onlineRoom.server', 'subject', 'teachers', 'substitutes', 'participants'])
            ->orderBy('starts_at')
            ->orderBy('class_sessions.id')
            ->get();

        if ($mode !== null) {
            $sessions = $sessions->filter(fn (ClassSession $session): bool => $session->deliveryMode() === $mode);
        }

        $attendance = Attendance::withoutTenantScope()->where('user_id', $user->getKey())->whereIn('session_id', $sessions->modelKeys())->get()->keyBy('session_id');
        $submissions = HomeworkSubmission::query()->where('user_id', $user->getKey())->whereIn('session_id', $sessions->modelKeys())->get()->keyBy('session_id');
        $holidays = Holiday::applyingIn($tenant)->whereDate('starts_on', '<=', $last)->whereDate('ends_on', '>=', $first)->get();

        $days = [];
        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'day_number' => (int) self::jalali($day, 'j'),
                'label' => self::jalali($day, 'l j F'),
                'is_today' => $day->isToday(),
                'is_friday' => $day->dayOfWeek === Weekday::Friday->value,
                'holiday' => $holidays->first(fn (Holiday $holiday): bool => $day->betweenIncluded($holiday->starts_on, $holiday->ends_on))?->title,
                'sessions' => $sessions
                    ->filter(fn (ClassSession $session): bool => $session->starts_at->isSameDay($day))
                    ->map(fn (ClassSession $session): array => [
                        ...$this->sessionCard($session, $attendance->get($session->getKey()), $submissions->get($session->getKey())),
                        ...($view === 'week' ? SessionCalendar::timelineMinutes($session) : []),
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return [
            'view' => $view,
            'date' => $date->toDateString(),
            'label' => $label,
            'previous' => $previous->toDateString(),
            'next' => $next->toDateString(),
            'today' => today()->toDateString(),
            'leading_blanks' => $view === 'month' ? Weekday::from($first->dayOfWeek)->position() : 0,
            'filters' => [
                'classroom' => $classroomId,
                'subject' => $subjectId,
                'mode' => $mode?->value,
                'subjects' => $subjects->map(fn (string $label, int $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'modes' => array_map(fn (ClassMode $mode): array => ['value' => $mode->value, 'label' => $mode->getLabel()], ClassMode::cases()),
            ],
            ...($view === 'week' ? app(SessionCalendar::class)->layoutTimeline($days, $sessions) : ['days' => $days]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionCard(ClassSession $session, ?Attendance $attendance = null, ?HomeworkSubmission $submission = null): array
    {
        $tone = SessionCalendar::tone($session);

        return [
            'id' => $session->getKey(),
            'class' => $session->classroom?->title ?? $session->kind->getLabel(),
            'title' => $session->title,
            'subject' => $session->subject?->title,
            'time' => $session->starts_at->format('H:i').'–'.$session->ends_at->format('H:i'),
            'location' => $session->physicalLocation(),
            'mode_label' => $session->deliveryMode()->getLabel(),
            // The platform it meets on online (ADR 0073); the way in is
            // added for the person themselves (MyClassController).
            'online_platform' => app(OnlineRooms::class)->forSession($session)?->platformName(),
            'teacher' => $session->isFree() ? $session->participantNames(SessionParticipantRole::Host) : $session->teacherNames(),
            'is_free' => $session->isFree(),
            'status' => $session->status->value,
            'status_label' => $session->status->getLabel(),
            'kind_label' => $session->kind->getLabel(),
            'tone' => $tone,
            'tone_label' => SessionCalendar::toneLabels()[$tone],
            'is_live' => $tone === 'live',
            'is_exam' => $session->kind === SessionKind::Exam,
            'has_homework' => $session->homework !== null,
            'my_attendance' => $attendance?->status->getLabel(),
            'my_homework' => match (true) {
                $session->homework === null || $submission === null => null,
                $submission->isGraded() && $submission->score !== null => 'نمره‌ی تکلیف: '.self::score($submission->score).' از '.($session->homework_max_score ?? config('class.homework.default_max_score')),
                default => 'تکلیف تحویل شد',
            },
        ];
    }

    /**
     * 18.50 → «18.5», 20.00 → «20».
     */
    public static function score(mixed $score): string
    {
        return rtrim(rtrim(number_format((float) $score, 2, '.', ''), '0'), '.');
    }

    public static function jalali(CarbonImmutable $date, string $format): string
    {
        return SessionCalendar::jalali($date, $format);
    }
}
