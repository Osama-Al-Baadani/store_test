<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\AbandonedCart;
use Illuminate\Auth\Access\HandlesAuthorization;

class AbandonedCartPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:AbandonedCart');
    }

    public function view(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('View:AbandonedCart');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:AbandonedCart');
    }

    public function update(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('Update:AbandonedCart');
    }

    public function delete(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('Delete:AbandonedCart');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:AbandonedCart');
    }

    public function restore(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('Restore:AbandonedCart');
    }

    public function forceDelete(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('ForceDelete:AbandonedCart');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:AbandonedCart');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:AbandonedCart');
    }

    public function replicate(AuthUser $authUser, AbandonedCart $abandonedCart): bool
    {
        return $authUser->can('Replicate:AbandonedCart');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:AbandonedCart');
    }

}