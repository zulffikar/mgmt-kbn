<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ScheduleMonth;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class ScheduleMonthPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ScheduleMonth');
    }

    public function view(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('View:ScheduleMonth');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ScheduleMonth');
    }

    public function update(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('Update:ScheduleMonth');
    }

    public function delete(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('Delete:ScheduleMonth');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ScheduleMonth');
    }

    public function restore(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('Restore:ScheduleMonth');
    }

    public function forceDelete(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('ForceDelete:ScheduleMonth');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ScheduleMonth');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ScheduleMonth');
    }

    public function replicate(AuthUser $authUser, ScheduleMonth $scheduleMonth): bool
    {
        return $authUser->can('Replicate:ScheduleMonth');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ScheduleMonth');
    }
}
