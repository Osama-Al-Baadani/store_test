<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\MarketingNotification;
use Illuminate\Auth\Access\HandlesAuthorization;

class MarketingNotificationPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:MarketingNotification');
    }

    public function view(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('View:MarketingNotification');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:MarketingNotification');
    }

    public function update(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('Update:MarketingNotification');
    }

    public function delete(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('Delete:MarketingNotification');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:MarketingNotification');
    }

    public function restore(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('Restore:MarketingNotification');
    }

    public function forceDelete(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('ForceDelete:MarketingNotification');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:MarketingNotification');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:MarketingNotification');
    }

    public function replicate(AuthUser $authUser, MarketingNotification $marketingNotification): bool
    {
        return $authUser->can('Replicate:MarketingNotification');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:MarketingNotification');
    }

}