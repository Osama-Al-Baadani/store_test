<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProductQtyLimit;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProductQtyLimitPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProductQtyLimit');
    }

    public function view(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('View:ProductQtyLimit');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProductQtyLimit');
    }

    public function update(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('Update:ProductQtyLimit');
    }

    public function delete(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('Delete:ProductQtyLimit');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ProductQtyLimit');
    }

    public function restore(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('Restore:ProductQtyLimit');
    }

    public function forceDelete(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('ForceDelete:ProductQtyLimit');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ProductQtyLimit');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ProductQtyLimit');
    }

    public function replicate(AuthUser $authUser, ProductQtyLimit $productQtyLimit): bool
    {
        return $authUser->can('Replicate:ProductQtyLimit');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ProductQtyLimit');
    }

}