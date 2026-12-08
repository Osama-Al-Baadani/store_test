<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\HomeDepartment;
use Illuminate\Auth\Access\HandlesAuthorization;

class HomeDepartmentPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:HomeDepartment');
    }

    public function view(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('View:HomeDepartment');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:HomeDepartment');
    }

    public function update(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('Update:HomeDepartment');
    }

    public function delete(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('Delete:HomeDepartment');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:HomeDepartment');
    }

    public function restore(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('Restore:HomeDepartment');
    }

    public function forceDelete(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('ForceDelete:HomeDepartment');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:HomeDepartment');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:HomeDepartment');
    }

    public function replicate(AuthUser $authUser, HomeDepartment $homeDepartment): bool
    {
        return $authUser->can('Replicate:HomeDepartment');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:HomeDepartment');
    }

}