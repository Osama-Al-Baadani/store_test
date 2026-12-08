<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\PhoneOtp;
use Illuminate\Auth\Access\HandlesAuthorization;

class PhoneOtpPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PhoneOtp');
    }

    public function view(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('View:PhoneOtp');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:PhoneOtp');
    }

    public function update(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('Update:PhoneOtp');
    }

    public function delete(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('Delete:PhoneOtp');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:PhoneOtp');
    }

    public function restore(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('Restore:PhoneOtp');
    }

    public function forceDelete(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('ForceDelete:PhoneOtp');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PhoneOtp');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PhoneOtp');
    }

    public function replicate(AuthUser $authUser, PhoneOtp $phoneOtp): bool
    {
        return $authUser->can('Replicate:PhoneOtp');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PhoneOtp');
    }

}