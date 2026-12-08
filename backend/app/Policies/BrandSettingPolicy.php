<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\BrandSetting;
use Illuminate\Auth\Access\HandlesAuthorization;

class BrandSettingPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BrandSetting');
    }

    public function view(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('View:BrandSetting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BrandSetting');
    }

    public function update(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('Update:BrandSetting');
    }

    public function delete(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('Delete:BrandSetting');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:BrandSetting');
    }

    public function restore(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('Restore:BrandSetting');
    }

    public function forceDelete(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('ForceDelete:BrandSetting');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BrandSetting');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BrandSetting');
    }

    public function replicate(AuthUser $authUser, BrandSetting $brandSetting): bool
    {
        return $authUser->can('Replicate:BrandSetting');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BrandSetting');
    }

}