<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\MediaLibraryItem;
use Illuminate\Auth\Access\HandlesAuthorization;

class MediaLibraryItemPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:MediaLibraryItem');
    }

    public function view(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('View:MediaLibraryItem');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:MediaLibraryItem');
    }

    public function update(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('Update:MediaLibraryItem');
    }

    public function delete(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('Delete:MediaLibraryItem');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:MediaLibraryItem');
    }

    public function restore(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('Restore:MediaLibraryItem');
    }

    public function forceDelete(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('ForceDelete:MediaLibraryItem');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:MediaLibraryItem');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:MediaLibraryItem');
    }

    public function replicate(AuthUser $authUser, MediaLibraryItem $mediaLibraryItem): bool
    {
        return $authUser->can('Replicate:MediaLibraryItem');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:MediaLibraryItem');
    }

}