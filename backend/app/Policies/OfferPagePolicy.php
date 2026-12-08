<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\OfferPage;
use Illuminate\Auth\Access\HandlesAuthorization;

class OfferPagePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:OfferPage');
    }

    public function view(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('View:OfferPage');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:OfferPage');
    }

    public function update(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('Update:OfferPage');
    }

    public function delete(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('Delete:OfferPage');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:OfferPage');
    }

    public function restore(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('Restore:OfferPage');
    }

    public function forceDelete(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('ForceDelete:OfferPage');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:OfferPage');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:OfferPage');
    }

    public function replicate(AuthUser $authUser, OfferPage $offerPage): bool
    {
        return $authUser->can('Replicate:OfferPage');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:OfferPage');
    }

}