<?php

namespace Modules\Class\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\ClassSession;

/**
 * Who may work on a session, and when (ADR 0024, ADR 0025, ADR 0070,
 * ADR 0235). The session's own teachers, invigilators and substitutes do
 * everything in it. Other members do what their class role grants in
 * sessions of its kind: staff at any time, past, present or future;
 * attendees from a few minutes before it starts until some days after.
 * Whoever may edit the class works from a few minutes before it starts.
 * Nobody works on a cancelled session. A free session (ADR 0216) has its
 * hosts as staff and is managed with the «جلسات آزاد» permissions.
 */
class SessionAccess
{
    /**
     * Why the user can't do the activity now, or null.
     */
    public function refusal(User $user, ClassSession $session, SessionActivity $activity, int $locksAfterDays, string $notAllowed): ?string
    {
        if ($session->status === SessionStatus::Cancelled) {
            return 'جلسه لغو شده است.';
        }

        if ($this->allowsStaff($user, $session, $activity)) {
            return null;
        }

        $canManage = $this->canManage($user, $session);

        if (! $canManage && ! $this->allows($user, $session, $activity)) {
            return $notAllowed;
        }

        if (now()->lessThan($session->starts_at->copy()->subMinutes((int) config('class.attendance.opens_minutes_before')))) {
            return 'از کمی پیش از شروع جلسه باز می‌شود.';
        }

        if (! $canManage && now()->greaterThan($session->starts_at->copy()->addDays($locksAfterDays)->endOfDay())) {
            return 'مهلت ثبت برای این جلسه گذشته است؛ مدیر کلاس می‌تواند آن را تغییر دهد.';
        }

        return null;
    }

    /**
     * May edit the session's class, or free sessions.
     */
    public function canManage(User $user, ClassSession $session): bool
    {
        return $session->isFree()
            ? $user->can('Update:FreeSession')
            : $session->classroom !== null && $user->can('update', $session->classroom);
    }

    /**
     * One of the session's teachers or substitutes, or a current member of its
     * class whose class role is not an attendee role (ADR 0070); a free
     * session's hosts. What they may do there is up to allows().
     */
    public function isClassStaff(User $user, ClassSession $session): bool
    {
        return $this->runsSession($user, $session) || $this->staffMembership($user, $session)->exists();
    }

    /**
     * Runs the session, or is a current member of its class whose role grants
     * the activity in sessions of its kind.
     */
    public function allows(User $user, ClassSession $session, SessionActivity $activity): bool
    {
        return $this->runsSession($user, $session) || $this->roleAllows($user, $session, $activity);
    }

    /**
     * A current member of its class whose role grants the activity in
     * sessions of its kind.
     */
    public function roleAllows(User $user, ClassSession $session, SessionActivity $activity): bool
    {
        return $this->membership($user, $session)->granted($activity, $session->kind)->exists();
    }

    /**
     * As allows(), but not through an attendee role.
     */
    public function allowsStaff(User $user, ClassSession $session, SessionActivity $activity): bool
    {
        return $this->runsSession($user, $session)
            || $this->staffMembership($user, $session)->granted($activity, $session->kind)->exists();
    }

    /**
     * One of its teachers, invigilators or substitutes; a free session's hosts.
     */
    private function runsSession(User $user, ClassSession $session): bool
    {
        if ($session->isFree()) {
            return $session->participantRoleOf($user) === SessionParticipantRole::Host;
        }

        return $session->teachers->contains(fn (User $teacher): bool => $teacher->is($user) || $teacher->pivot->substitute_id === $user->getKey());
    }

    /**
     * @return Builder<ClassMember>
     */
    private function membership(User $user, ClassSession $session): Builder
    {
        return ClassMember::withoutTenantScope()
            ->where('classroom_id', $session->classroom_id)
            ->where('user_id', $user->getKey())
            ->current();
    }

    /**
     * @return Builder<ClassMember>
     */
    private function staffMembership(User $user, ClassSession $session): Builder
    {
        return $this->membership($user, $session)
            ->whereHas('classRole', fn (Builder $role) => $role->where('is_attendee', false));
    }
}
