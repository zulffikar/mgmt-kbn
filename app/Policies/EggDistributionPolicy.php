<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EggDistribution;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class EggDistributionPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:EggDistribution');
    }

    public function view(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('View:EggDistribution');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:EggDistribution');
    }

    public function update(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('Update:EggDistribution');
    }

    public function delete(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('Delete:EggDistribution');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:EggDistribution');
    }

    public function restore(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('Restore:EggDistribution');
    }

    public function forceDelete(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('ForceDelete:EggDistribution');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:EggDistribution');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:EggDistribution');
    }

    public function replicate(AuthUser $authUser, EggDistribution $eggDistribution): bool
    {
        return $authUser->can('Replicate:EggDistribution');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:EggDistribution');
    }
}
