<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkflowCase;

/**
 * The cartable admits step assignees and overdue follow-up recipients
 * (ADR 0016). The resource is excluded from Shield's generation.
 * WorkflowEngine checks who may change a case.
 */
class WorkflowCasePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, WorkflowCase $workflowCase): bool
    {
        return $workflowCase->isVisibleInCartableTo($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WorkflowCase $workflowCase): bool
    {
        return false;
    }

    public function delete(User $user, WorkflowCase $workflowCase): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
