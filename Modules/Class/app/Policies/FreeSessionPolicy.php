<?php

declare(strict_types=1);

namespace Modules\Class\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;
use Modules\Class\Models\FreeSession;

class FreeSessionPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:FreeSession');
    }

    public function view(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('View:FreeSession');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:FreeSession');
    }

    public function update(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('Update:FreeSession');
    }

    public function delete(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('Delete:FreeSession');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:FreeSession');
    }

    public function restore(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('Restore:FreeSession');
    }

    public function forceDelete(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('ForceDelete:FreeSession');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:FreeSession');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:FreeSession');
    }

    public function replicate(AuthUser $authUser, FreeSession $freeSession): bool
    {
        return $authUser->can('Replicate:FreeSession');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:FreeSession');
    }
}
