<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\BrowseSection;
use Illuminate\Auth\Access\HandlesAuthorization;

class BrowseSectionPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BrowseSection');
    }

    public function view(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('View:BrowseSection');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BrowseSection');
    }

    public function update(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('Update:BrowseSection');
    }

    public function delete(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('Delete:BrowseSection');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:BrowseSection');
    }

    public function restore(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('Restore:BrowseSection');
    }

    public function forceDelete(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('ForceDelete:BrowseSection');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BrowseSection');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BrowseSection');
    }

    public function replicate(AuthUser $authUser, BrowseSection $browseSection): bool
    {
        return $authUser->can('Replicate:BrowseSection');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BrowseSection');
    }

}