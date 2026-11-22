<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SwapRequest;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SwapRequestPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SwapRequest');
    }

    public function view(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('View:SwapRequest');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SwapRequest');
    }

    public function update(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('Update:SwapRequest');
    }

    public function delete(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('Delete:SwapRequest');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:SwapRequest');
    }

    public function restore(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('Restore:SwapRequest');
    }

    public function forceDelete(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('ForceDelete:SwapRequest');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:SwapRequest');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:SwapRequest');
    }

    public function replicate(AuthUser $authUser, SwapRequest $swapRequest): bool
    {
        return $authUser->can('Replicate:SwapRequest');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SwapRequest');
    }
}
