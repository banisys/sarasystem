<?php

namespace App\Workflow;

use App\Filament\Resources\WorkflowCases\WorkflowCaseResource;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowCase;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Runs workflow cases (ADR 0016). Every change of a case goes through here:
 * it checks that the actor is the current assignee and that the case is
 * still at the step they saw, writes the history and tells the next
 * assignees through database notifications.
 */
class WorkflowEngine
{
    /**
     * Start the workflow for a record, at its first step. The case belongs
     * to the record's tenant.
     */
    public function start(Workflow $workflow, Model $subject, ?User $actor = null): WorkflowCase
    {
        $steps = $workflow->stepList();

        if ($steps === []) {
            throw new WorkflowActionDenied('این فرایند هیچ مرحله‌ای ندارد.');
        }

        if (! $steps[0]->hasTenant()) {
            throw new WorkflowActionDenied('مرحله‌ی اول فرایند باید '.config('madreseyeto.tenant_label').' ثابت داشته باشد.');
        }

        $handler = WorkflowSubjects::for($workflow->subject_type);

        return DB::transaction(function () use ($workflow, $subject, $actor, $steps, $handler): WorkflowCase {
            $case = WorkflowCase::query()->create([
                'tenant_id' => $subject->getAttribute('tenant_id'),
                'workflow_id' => $workflow->getKey(),
                'workflow_name' => $workflow->name,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'steps' => array_map(fn (WorkflowStep $step): array => $step->toArray(), $steps),
                'status' => CaseStatus::InProgress,
            ]);

            $case->setRelation('subject', $subject);
            $this->log($case, $actor, CaseActionType::Started, to: 0);
            $this->enter($case, 0, $handler);

            return $case;
        });
    }

    /**
     * Approve the current step: on to the next one, or, at the last step,
     * finish the case (the subject's completed() gets $data). When the next
     * step's tenant is chosen at run time, $nextTenantId is the actor's
     * choice (ADR 0239).
     *
     * @param  array<string, mixed>  $data
     */
    public function approve(WorkflowCase $case, User $actor, ?string $comment = null, array $data = [], ?int $nextTenantId = null): void
    {
        $this->act($case, $actor, function (WorkflowCase $case, WorkflowSubject $handler) use ($actor, $comment, $data, $nextTenantId): void {
            $from = $case->current_step;

            // e.g. the step's documents are not uploaded or checked yet (ADR 0019).
            foreach (WorkflowStepExtensions::all() as $extension) {
                $extension->beforeApprove($case, $case->currentStep());
            }

            if (! $case->isLastStep()) {
                $choice = $this->chooseTenant($case, $from + 1, $nextTenantId);
                $this->log($case, $actor, CaseActionType::Approved, $from, $from + 1, $comment, $choice);
                $this->enter($case, $from + 1, $handler);

                return;
            }

            $this->finish($case, CaseStatus::Completed);
            $this->log($case, $actor, CaseActionType::Completed, $from, comment: $comment);
            $handler->completed($case, $actor, $data);
        });
    }

    public function reject(WorkflowCase $case, User $actor, string $comment): void
    {
        $this->act($case, $actor, function (WorkflowCase $case, WorkflowSubject $handler) use ($actor, $comment): void {
            $this->ensureAllowed($case, StepAction::Reject);

            $from = $case->current_step;
            $this->finish($case, CaseStatus::Rejected);
            $this->log($case, $actor, CaseActionType::Rejected, $from, comment: $comment);
            $handler->rejected($case, $actor);
        });
    }

    /**
     * Send the case back to an earlier step.
     */
    public function returnTo(WorkflowCase $case, User $actor, int $step, string $comment): void
    {
        $this->act($case, $actor, function (WorkflowCase $case, WorkflowSubject $handler) use ($actor, $step, $comment): void {
            $this->ensureAllowed($case, StepAction::Return);

            if ($step < 0 || $step >= $case->current_step) {
                throw new WorkflowActionDenied('فقط به یکی از مرحله‌های قبل می‌توان برگرداند.');
            }

            $this->log($case, $actor, CaseActionType::Returned, $case->current_step, $step, $comment);
            $this->enter($case, $step, $handler);
        });
    }

    /**
     * Take the case, so it leaves the cartable of the role's other holders.
     */
    public function claim(WorkflowCase $case, User $actor): void
    {
        $this->act($case, $actor, function (WorkflowCase $case) use ($actor): void {
            if ($case->claimed_by_id !== null) {
                return;
            }

            $case->update(['claimed_by_id' => $actor->getKey(), 'claimed_at' => now()]);
            $this->log($case, $actor, CaseActionType::Claimed, $case->current_step);
        });
    }

    public function release(WorkflowCase $case, User $actor): void
    {
        $this->act($case, $actor, function (WorkflowCase $case) use ($actor): void {
            if ($case->claimed_by_id === null) {
                return;
            }

            $case->update(['claimed_by_id' => null, 'claimed_at' => null]);
            $this->log($case, $actor, CaseActionType::Released, $case->current_step);
        });
    }

    public function comment(WorkflowCase $case, User $actor, string $comment): void
    {
        $this->act($case, $actor, fn (WorkflowCase $case) => $this->log($case, $actor, CaseActionType::Commented, $case->current_step, comment: $comment));
    }

    /**
     * Change the subject through the subject's edit form; the history keeps
     * the old and new values.
     *
     * @param  array<string, mixed>  $data
     */
    public function edit(WorkflowCase $case, User $actor, array $data): void
    {
        $this->act($case, $actor, function (WorkflowCase $case, WorkflowSubject $handler) use ($actor, $data): void {
            $this->ensureAllowed($case, StepAction::Edit);

            $subject = $case->subject;
            $before = $subject->getRawOriginal();
            $handler->saveEdit($subject, $data);

            $changes = $handler->changes($subject, $before);

            if ($changes !== []) {
                $this->log($case, $actor, CaseActionType::Edited, $case->current_step, changes: $changes);
            }
        });
    }

    /**
     * Note in the history that the subject was changed outside the
     * workflow, e.g. the applicant sent the form again.
     */
    public function recordSubjectUpdate(WorkflowCase $case, ?string $comment = null): void
    {
        $this->log($case, null, CaseActionType::SubjectUpdated, $case->current_step, comment: $comment);
    }

    /**
     * Whether the user may act on the case now: it is in progress and in
     * their cartable.
     */
    public function canAct(WorkflowCase $case, User $user): bool
    {
        return $case->isInProgress() && $case->isAssignedTo($user);
    }

    /**
     * Users whose cartable gets the step.
     *
     * @return Collection<int, User>
     */
    public function assignees(WorkflowStep $step): Collection
    {
        if ($step->assigneeType === AssigneeType::User) {
            return User::query()->whereKey($step->userId)->get();
        }

        return User::query()->whereIn('id', $this->usersWithRole($step->roleId, $step->tenantId))->get();
    }

    /**
     * Tenants the previous step's assignee may send a step to, when its
     * tenant is chosen at run time: active tenants where someone holds the
     * step's role, so the case never waits in an empty cartable (ADR 0239).
     *
     * @return Collection<int, Tenant>
     */
    public function tenantChoices(WorkflowStep $step): Collection
    {
        if (! $step->tenantChosenByPreviousStep || $step->roleId === null) {
            return new Collection;
        }

        return Tenant::query()->active()
            ->whereIn('id', DB::table(config('permission.table_names.model_has_roles'))
                ->select('tenant_id')
                ->where('model_type', (new User)->getMorphClass())
                ->where('role_id', $step->roleId))
            ->orderBy('name')
            ->get();
    }

    public function notifyOverdueSteps(): void
    {
        // The scheduler covers every owner tenant. Delivery runs in the step's tenant.
        foreach (WorkflowCase::withoutTenantScope()->awaitingFollowUp()->with('assigneeTenant')->lazyById(100) as $candidate) {
            $tenant = $candidate->assigneeTenant;

            if ($tenant?->is_active) {
                rescue(fn () => $tenant->execute(fn () => $this->notifyOverdueStep($candidate->getKey(), $tenant)));
            }
        }
    }

    private function notifyOverdueStep(int $caseId, Tenant $tenant): void
    {
        DB::transaction(function () use ($caseId, $tenant): void {
            $case = WorkflowCase::withoutTenantScope()
                ->where('assignee_tenant_id', $tenant->getKey())
                ->awaitingFollowUp()
                ->lockForUpdate()
                ->find($caseId);
            $step = $case?->currentStep();

            if ($step === null) {
                return;
            }

            $recipients = User::query()->workflowFollowersIn($tenant)
                ->when(
                    $case->follow_up_role_id !== null,
                    fn (Builder $users) => $users->whereIn('id', $this->usersWithRole($case->follow_up_role_id, $tenant->getKey())),
                    fn (Builder $users) => $users->whereKey($case->follow_up_user_id),
                )
                ->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $notification = $this->caseNotification(
                $case,
                $tenant,
                'پایان مهلت مرحله؛ نیازمند پیگیری',
                "مهلت مرحلهٔ «{$step->name}» برای {$case->title()} به پایان رسیده است.",
                'heroicon-o-clock',
            );

            foreach ($recipients as $user) {
                $user->notifyNow($notification->toDatabase());
            }

            $case->update(['step_followed_up_at' => now()]);
        });
    }

    private function usersWithRole(?int $roleId, int $tenantId): QueryBuilder
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->select(config('permission.column_names.model_morph_key'))
            ->where('model_type', (new User)->getMorphClass())
            ->where('role_id', $roleId)
            ->where('tenant_id', $tenantId);
    }

    /**
     * Lock the case, check the actor still may act on it at the step they
     * saw, then run the change.
     *
     * @param  Closure(WorkflowCase, WorkflowSubject<Model>): void  $change
     */
    private function act(WorkflowCase $case, User $actor, Closure $change): void
    {
        $seenStep = $case->current_step;

        DB::transaction(function () use ($case, $actor, $change, $seenStep): void {
            $locked = WorkflowCase::withoutTenantScope()->lockForUpdate()->findOrFail($case->getKey());

            if (! $locked->isInProgress() || $locked->current_step !== $seenStep) {
                throw new WorkflowActionDenied('این پرونده در این فاصله به مرحله‌ی دیگری رفته است.');
            }

            if (! $this->canAct($locked, $actor)) {
                throw new WorkflowActionDenied('این پرونده در کارتابل شما نیست.');
            }

            $change($locked, WorkflowSubjects::for($locked->subject_type));

            $case->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }

    /**
     * Put the actor's choice of tenant into the case's copy of the next
     * step, when that step's tenant is chosen at run time. Returns the
     * history line of the choice.
     *
     * @return array<string, array{label: string, old: mixed, new: mixed}>|null
     */
    private function chooseTenant(WorkflowCase $case, int $index, ?int $tenantId): ?array
    {
        $step = $case->step($index);

        if ($step === null || ! $step->tenantChosenByPreviousStep) {
            return null;
        }

        $tenantLabel = config('madreseyeto.tenant_label');

        if ($tenantId === null) {
            throw new WorkflowActionDenied("{$tenantLabel} مرحله‌ی «{$step->name}» را انتخاب کنید.");
        }

        $tenant = $this->tenantChoices($step)->firstWhere('id', $tenantId);

        if (! $tenant instanceof Tenant) {
            throw new WorkflowActionDenied("در این {$tenantLabel} کسی مسئول مرحله‌ی «{$step->name}» نیست.");
        }

        $steps = $case->steps;
        $steps[$index]['tenant_id'] = $tenant->getKey();
        $case->steps = $steps;

        return ['tenant' => [
            'label' => "{$tenantLabel} مرحله‌ی «{$step->name}»",
            'old' => $step->hasTenant() ? $step->tenantName() : null,
            'new' => $tenant->name,
        ]];
    }

    private function ensureAllowed(WorkflowCase $case, StepAction $action): void
    {
        if (! $case->currentStep()?->allows($action)) {
            throw new WorkflowActionDenied("«{$action->getLabel()}» در این مرحله مجاز نیست.");
        }
    }

    /**
     * @param  WorkflowSubject<Model>  $handler
     */
    private function enter(WorkflowCase $case, int $index, WorkflowSubject $handler): void
    {
        $step = $case->step($index) ?? throw new WorkflowActionDenied('مرحله پیدا نشد.');

        if (! $step->hasTenant()) {
            throw new WorkflowActionDenied(config('madreseyeto.tenant_label')." مرحله‌ی «{$step->name}» تعیین نشده است.");
        }

        $startedAt = now();
        $deadline = $step->deadline;
        $followUpRole = $deadline?->recipientType === AssigneeType::Role
            ? Role::query()->sharedLock()->find($deadline->recipientId)
            : null;
        $followUpUser = $deadline?->recipientType === AssigneeType::User
            ? User::query()->sharedLock()->find($deadline->recipientId)
            : null;

        $case->update([
            'current_step' => $index,
            'assignee_tenant_id' => $step->tenantId,
            'assignee_role_id' => $step->roleId,
            'assignee_user_id' => $step->userId,
            'claimed_by_id' => null,
            'claimed_at' => null,
            'step_started_at' => $startedAt,
            'step_due_at' => $deadline === null ? null : $startedAt->copy()->addMinutes($deadline->minutes()),
            'step_followed_up_at' => null,
            'follow_up_role_id' => $followUpRole?->getKey(),
            'follow_up_user_id' => $followUpUser?->getKey(),
        ]);

        $handler->moved($case);
        $this->notifyAssignees($case, $step, $handler);
    }

    private function finish(WorkflowCase $case, CaseStatus $status): void
    {
        $case->update([
            'status' => $status,
            'current_step' => null,
            'assignee_tenant_id' => null,
            'assignee_role_id' => null,
            'assignee_user_id' => null,
            'claimed_by_id' => null,
            'claimed_at' => null,
            'step_due_at' => null,
            'step_followed_up_at' => null,
            'follow_up_role_id' => null,
            'follow_up_user_id' => null,
            'finished_at' => now(),
        ]);
    }

    /**
     * @param  array<string, array{label: string, old: mixed, new: mixed}>|null  $changes
     */
    private function log(WorkflowCase $case, ?User $actor, CaseActionType $type, ?int $from = null, ?int $to = null, ?string $comment = null, ?array $changes = null): void
    {
        $case->actions()->create([
            'user_id' => $actor?->getKey(),
            'type' => $type,
            'from_step' => $from,
            'to_step' => $to,
            'comment' => filled($comment) ? $comment : null,
            'changes' => $changes,
        ]);
    }

    /**
     * Bell notification for everyone whose cartable just got the case. Sent
     * now, not queued: no queue worker is needed for the cartable to work.
     *
     * @param  WorkflowSubject<Model>  $handler
     */
    private function notifyAssignees(WorkflowCase $case, WorkflowStep $step, WorkflowSubject $handler): void
    {
        $tenant = Tenant::query()->find($step->tenantId);

        if ($tenant === null) {
            return;
        }

        $notification = $this->caseNotification(
            $case,
            $tenant,
            'پرونده‌ی جدید در کارتابل',
            "{$handler->title($case->subject)} — مرحله‌ی «{$step->name}» در {$tenant->name}",
            'heroicon-o-inbox-arrow-down',
        );

        foreach ($this->assignees($step) as $user) {
            $user->notifyNow($notification->toDatabase());
        }
    }

    private function caseNotification(WorkflowCase $case, Tenant $tenant, string $title, string $body, string $icon): Notification
    {
        return Notification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->actions([
                Action::make('open')
                    ->label('مشاهده')
                    ->url(WorkflowCaseResource::getUrl('view', ['record' => $case], panel: 'admin', tenant: $tenant))
                    ->markAsRead(),
            ]);
    }
}
