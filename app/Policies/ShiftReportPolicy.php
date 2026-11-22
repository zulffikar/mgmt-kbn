<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShiftReport;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class ShiftReportPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ShiftReport');
    }

    public function view(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('View:ShiftReport');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ShiftReport');
    }

    public function update(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('Update:ShiftReport');
    }

    public function delete(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('Delete:ShiftReport');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ShiftReport');
    }

    public function restore(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('Restore:ShiftReport');
    }

    public function forceDelete(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('ForceDelete:ShiftReport');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ShiftReport');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ShiftReport');
    }

    public function replicate(AuthUser $authUser, ShiftReport $shiftReport): bool
    {
        return $authUser->can('Replicate:ShiftReport');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ShiftReport');
    }
}
