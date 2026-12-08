<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use App\Workflow\CaseStatus;
use App\Workflow\WorkflowStep;
use App\Workflow\WorkflowSubjects;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * One record going through a workflow («پرونده»), ADR 0016. It belongs to
 * its subject's tenant, but its current step may sit in another tenant's
 * cartable: visibleInCartable() reads eligible cases across owners.
 * Changed only through App\Workflow\WorkflowEngine.
 *
 * @property list<array<string, mixed>> $steps
 */
#[Fillable([
    'tenant_id', 'workflow_id', 'workflow_name', 'subject_type', 'subject_id', 'steps', 'status', 'current_step',
    'assignee_tenant_id', 'assignee_role_id', 'assignee_user_id', 'claimed_by_id', 'claimed_at', 'step_started_at', 'finished_at',
    'step_due_at', 'step_followed_up_at', 'follow_up_role_id', 'follow_up_user_id',
])]
class WorkflowCase extends Model
{
    use BelongsToTenant;

    /**
     * The record the case is about. Read without the tenant scope: the case
     * is shown in its assignee's tenant, which may not own the subject, and
     * whoever reached the case may see its subject.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * @return HasMany<WorkflowCaseAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(WorkflowCaseAction::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function assigneeTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'assignee_tenant_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assigneeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function assigneeRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'assignee_role_id');
    }

    /**
     * Who the current step waits for, e.g. «مدیر شعبه (شعبه غرب)»; null
     * once the case is finished.
     */
    public function assigneeName(): ?string
    {
        if (! $this->isInProgress()) {
            return null;
        }

        $who = $this->claimedBy?->name ?? $this->assigneeUser?->name ?? $this->assigneeRole?->display_name;

        return $who === null ? null : trim($who.($this->assigneeTenant ? " ({$this->assigneeTenant->name})" : ''));
    }

    /**
     * The subject's title, e.g. «درخواست همکاری علی رضایی».
     */
    public function title(): string
    {
        $handler = WorkflowSubjects::find($this->subject_type);
        $subject = $this->subject;

        return $handler !== null && $subject !== null ? $handler->title($subject) : "پرونده‌ی {$this->getKey()}";
    }

    /**
     * @return list<WorkflowStep>
     */
    public function stepList(): array
    {
        return array_map(fn (array $step): WorkflowStep => WorkflowStep::fromArray($step), array_values($this->steps ?? []));
    }

    public function step(int $index): ?WorkflowStep
    {
        return $this->stepList()[$index] ?? null;
    }

    public function currentStep(): ?WorkflowStep
    {
        return $this->current_step === null ? null : $this->step($this->current_step);
    }

    public function isLastStep(): bool
    {
        return $this->current_step !== null && $this->current_step === count($this->steps) - 1;
    }

    public function isInProgress(): bool
    {
        return $this->status === CaseStatus::InProgress;
    }

    public function isStepOverdue(): bool
    {
        return $this->isInProgress() && $this->step_due_at?->lte(now()) === true;
    }

    /**
     * Cases waiting for the user in the tenant's cartable: the current step
     * goes to them, or to a role they hold there, and nobody else has
     * claimed it. Across owner tenants (see the class comment).
     *
     * @return Builder<WorkflowCase>
     */
    public static function assignedTo(User $user, Tenant $tenant): Builder
    {
        return static::openIn($tenant)
            ->where(fn (Builder $query) => self::whereAssignedTo($query, $user, self::rolesInStepTenant($user)));
    }

    /**
     * @param  Tenant|list<int>  $tenants  The step tenants the panel user may access.
     * @return Builder<WorkflowCase>
     */
    public static function visibleInCartable(User $user, Tenant|array $tenants): Builder
    {
        $roles = self::rolesInStepTenant($user);
        $eligibleFollower = User::query()->workflowFollowersIn('workflow_cases.assignee_tenant_id')->whereKey($user->getKey());

        return static::openIn($tenants)->where(fn (Builder $query) => $query
            ->where(fn (Builder $assigned) => self::whereAssignedTo($assigned, $user, clone $roles))
            ->orWhere(fn (Builder $followUp) => $followUp
                ->whereNotNull('step_followed_up_at')
                ->whereExists($eligibleFollower->toBase())
                ->where(fn (Builder $recipient) => $recipient
                    ->where('follow_up_user_id', $user->getKey())
                    ->orWhereIn('follow_up_role_id', $roles))));
    }

    /** @param Builder<WorkflowCase> $query */
    public function scopeAwaitingFollowUp(Builder $query): void
    {
        $query->where('status', CaseStatus::InProgress)
            ->whereNull('step_followed_up_at')
            ->where('step_due_at', '<=', now())
            ->where(fn (Builder $recipient) => $recipient
                ->whereNotNull('follow_up_role_id')
                ->orWhereNotNull('follow_up_user_id'));
    }

    /**
     * @param  Tenant|list<int>  $tenants
     * @return Builder<WorkflowCase>
     */
    private static function openIn(Tenant|array $tenants): Builder
    {
        return static::withoutTenantScope()
            ->where('status', CaseStatus::InProgress)
            ->whereIn('assignee_tenant_id', $tenants instanceof Tenant ? [$tenants->getKey()] : $tenants);
    }

    /** @param Builder<WorkflowCase> $query */
    private static function whereAssignedTo(Builder $query, User $user, QueryBuilder $roles): void
    {
        $query->where(fn (Builder $claim) => $claim->whereNull('claimed_by_id')->orWhere('claimed_by_id', $user->getKey()))
            ->where(fn (Builder $query) => $query
                ->where('assignee_user_id', $user->getKey())
                ->orWhereIn('assignee_role_id', $roles));
    }

    private static function rolesInStepTenant(User $user): QueryBuilder
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->select('role_id')
            ->where(config('permission.column_names.model_morph_key'), $user->getKey())
            ->where('model_type', $user->getMorphClass())
            ->whereColumn('tenant_id', 'workflow_cases.assignee_tenant_id');
    }

    public function isAssignedTo(User $user): bool
    {
        $tenant = $this->assignee_tenant_id === null ? null : Tenant::query()->find($this->assignee_tenant_id);

        return $tenant !== null && static::assignedTo($user, $tenant)->whereKey($this->getKey())->exists();
    }

    public function isVisibleInCartableTo(User $user): bool
    {
        $tenant = $this->assigneeTenant;

        return $tenant !== null && static::visibleInCartable($user, $tenant)->whereKey($this->getKey())->exists();
    }

    protected function casts(): array
    {
        return [
            'status' => CaseStatus::class,
            'steps' => 'array',
            'claimed_at' => 'datetime',
            'step_started_at' => 'datetime',
            'step_due_at' => 'datetime',
            'step_followed_up_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
