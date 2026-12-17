<?php

namespace Modules\Class\Services;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Filament\Actions\SessionActions;
use Modules\Class\Filament\Resources\ClassSessions\ClassSessionResource;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\ClassSession;
use Modules\Exam\Interfaces\ExamContextSource;
use Modules\Exam\Support\ExamContext;
use Modules\Exam\Support\ExamContexts;

/** Class integrates through Exam's extension contract, without using its models. */
class SessionExamSource implements ExamContextSource
{
    public const TYPE = 'class-session';

    public function tenantForVisit(int $id, User $user): ?Tenant
    {
        $availableTenants = $user->isSuperAdmin() ? Tenant::query() : $user->tenants();

        return $availableTenants->active()
            ->whereIn('tenants.id', ClassSession::withoutTenantScope()->takingPlace()->whereKey($id)->select('tenant_id'))
            ->first();
    }

    public function resolve(int $id, User $user): ?ExamContext
    {
        $session = ClassSession::query()->takingPlace()->with(['classroom', 'teachers'])->find($id);
        if ($session?->classroom === null) {
            return null;
        }

        $canEditClass = $user->can('update', $session->classroom);
        $canManage = $canEditClass || app(SessionAccess::class)->allows($user, $session, SessionActivity::Exams);
        $canParticipate = $this->participantIds($user)->whereKey($id)->exists();
        if (! $canManage && ! $canParticipate) {
            return null;
        }

        return new ExamContext(
            self::TYPE, $id, $session->tenant_id,
            $session->classroom->title.' · '.SessionActions::when($session),
            $session->starts_at, $session->ends_at,
            app(MyClasses::class)->canSee($user, $session)
                ? route('my-classes.session', $session)
                : ClassSessionResource::detailsUrl($session, $session->tenant),
            $canManage, $canParticipate,
            adminCreateReturnUrl: $canEditClass && $session->kind === SessionKind::Exam
                ? ClassSessionResource::detailsUrl($session, $session->tenant)
                : null,
            singleExamSessionUrl: $session->kind === SessionKind::Exam ? ClassSessionResource::detailsUrl($session, $session->tenant) : null,
            classTitle: $session->classroom->title,
        );
    }

    public function participantIds(User $user): Builder
    {
        return ClassSession::query()->select('class_sessions.id')->takingPlace()
            ->whereExists(ClassMember::query()->selectRaw('1')->attendees()
                ->where('user_id', $user->getKey())
                ->whereColumn('class_members.classroom_id', 'class_sessions.classroom_id')
                ->where(fn (Builder $members) => $members->whereNull('joined_on')->orWhereRaw('joined_on <= class_sessions.starts_at::date'))
                ->where(fn (Builder $members) => $members->whereNull('left_on')->orWhereRaw('left_on >= class_sessions.starts_at::date')));
    }

    public function hasTeachingStaff(User $user): bool
    {
        return ClassMember::query()->where('user_id', $user->id)->current()
            ->where(fn (Builder $members) => $members->whereNull('joined_on')->orWhereDate('joined_on', '<=', today()))
            ->granted(SessionActivity::Exams)
            ->exists()
            || ClassSession::query()->takingPlace()->withTeacher($user)->exists();
    }

    public function performanceDetailsFor(array $contextIds): array
    {
        return ClassSession::query()->takingPlace()->whereKey($contextIds)
            ->with(['subject:id,title', 'classroom:id,title'])
            ->get(['id', 'subject_id', 'classroom_id', 'title', 'starts_at', 'ends_at'])
            ->filter(fn (ClassSession $session): bool => $session->classroom !== null)
            ->mapWithKeys(fn (ClassSession $session): array => [
                $session->id => [
                    'subject' => $session->subject?->only('id', 'title'),
                    'session' => [
                        'title' => $session->title,
                        'classroom' => $session->classroom->title,
                        'starts_at' => $session->starts_at->toIso8601String(),
                        'ends_at' => $session->ends_at->toIso8601String(),
                    ],
                ],
            ])->all();
    }

    public function link(ClassSession $session, User $user): ?string
    {
        return $this->panelLinks($session, $user)['exams_url'];
    }

    /** @return array{exams_url: ?string, exam_paper_url: ?string} */
    public function panelLinks(ClassSession $session, User $user): array
    {
        $context = $this->resolve($session->getKey(), $user);

        return [
            'exams_url' => $context ? app(ExamContexts::class)->url($context->type, $context->id) : null,
            'exam_paper_url' => $context?->paperUrl(),
        ];
    }
}
