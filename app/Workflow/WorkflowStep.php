<?php

namespace App\Workflow;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;

/**
 * One step of a workflow, as stored in `workflows.steps` and copied into
 * `workflow_cases.steps` (ADR 0016).
 *
 * A step whose tenant is chosen at run time (ADR 0239) has no tenant in the
 * definition (`tenantId` 0); the previous step's assignee picks it when
 * approving, and the case's copy of the step keeps that choice.
 */
final readonly class WorkflowStep
{
    /**
     * @param  list<StepAction>  $actions
     * @param  array<string, array<string, mixed>>  $extensions  settings of module step extensions, by key (StepExtension)
     */
    public function __construct(
        public string $name,
        public int $tenantId,
        public AssigneeType $assigneeType,
        public ?int $roleId,
        public ?int $userId,
        public array $actions,
        public array $extensions = [],
        public ?WorkflowStepDeadline $deadline = null,
        public bool $tenantChosenByPreviousStep = false,
    ) {}

    /**
     * @param  array{name?: string, tenant_id?: int|string|null, tenant_chosen_by_previous_step?: bool|null, assignee_type?: string, role_id?: int|string|null, user_id?: int|string|null, actions?: list<string>, extensions?: array<string, array<string, mixed>>|null, deadline?: array<string, mixed>|null}  $data
     */
    public static function fromArray(array $data): self
    {
        $assigneeType = AssigneeType::from($data['assignee_type'] ?? AssigneeType::Role->value);
        $tenantChosen = (bool) ($data['tenant_chosen_by_previous_step'] ?? false) && $assigneeType === AssigneeType::Role;

        return new self(
            name: (string) ($data['name'] ?? ''),
            tenantId: (int) ($data['tenant_id'] ?? 0),
            assigneeType: $assigneeType,
            roleId: $assigneeType === AssigneeType::Role && filled($data['role_id'] ?? null) ? (int) $data['role_id'] : null,
            userId: $assigneeType === AssigneeType::User && filled($data['user_id'] ?? null) ? (int) $data['user_id'] : null,
            actions: array_values(array_filter(array_map(fn (string $action): ?StepAction => StepAction::tryFrom($action), $data['actions'] ?? []))),
            extensions: array_filter((array) ($data['extensions'] ?? []), 'is_array'),
            deadline: WorkflowStepDeadline::fromArray($data['deadline'] ?? []),
            tenantChosenByPreviousStep: $tenantChosen,
        );
    }

    /**
     * @return array{name: string, tenant_id: int|null, tenant_chosen_by_previous_step?: true, assignee_type: string, role_id: int|null, user_id: int|null, actions: list<string>, extensions: array<string, array<string, mixed>>, deadline?: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'tenant_id' => $this->hasTenant() ? $this->tenantId : null,
            ...$this->tenantChosenByPreviousStep ? ['tenant_chosen_by_previous_step' => true] : [],
            'assignee_type' => $this->assigneeType->value,
            'role_id' => $this->roleId,
            'user_id' => $this->userId,
            'actions' => array_map(fn (StepAction $action): string => $action->value, $this->actions),
            'extensions' => $this->extensions,
            ...$this->deadline === null ? [] : ['deadline' => $this->deadline->toArray()],
        ];
    }

    /**
     * A step extension's settings in this step.
     *
     * @return array<string, mixed>
     */
    public function extension(string $key): array
    {
        return $this->extensions[$key] ?? [];
    }

    /**
     * Whether the step has its tenant: a fixed one, or one already chosen.
     */
    public function hasTenant(): bool
    {
        return $this->tenantId > 0;
    }

    /**
     * Where a step goes before its tenant is chosen, e.g. «شعبه انتخابی مرحله‌ی قبل».
     */
    public static function chosenTenantLabel(): string
    {
        return config('madreseyeto.tenant_label').' انتخابی مرحله‌ی قبل';
    }

    public function tenantName(): string
    {
        if (! $this->hasTenant()) {
            return $this->tenantChosenByPreviousStep ? self::chosenTenantLabel() : '؟';
        }

        return Tenant::query()->find($this->tenantId)?->name ?? '؟';
    }

    public function allows(StepAction $action): bool
    {
        return in_array($action, $this->actions, true);
    }

    /**
     * e.g. «مدیر شعبه در شعبه‌ی غرب», «علی رضایی در ستاد» or, before the
     * tenant is chosen, «مدیر شعبه در شعبه انتخابی مرحله‌ی قبل».
     */
    public function assigneeLabel(): string
    {
        $assignee = match ($this->assigneeType) {
            AssigneeType::Role => Role::query()->find($this->roleId)?->display_name ?? 'نقش حذف‌شده',
            AssigneeType::User => User::query()->find($this->userId)?->name ?? 'کاربر حذف‌شده',
        };

        return "{$assignee} در {$this->tenantName()}";
    }
}
