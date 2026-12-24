<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\PoPembelian;
use Illuminate\Auth\Access\HandlesAuthorization;

class PoPembelianPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PoPembelian');
    }

    public function view(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('View:PoPembelian');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:PoPembelian');
    }

    public function update(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('Update:PoPembelian');
    }

    public function delete(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('Delete:PoPembelian');
    }

    public function restore(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('Restore:PoPembelian');
    }

    public function forceDelete(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('ForceDelete:PoPembelian');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PoPembelian');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PoPembelian');
    }

    public function replicate(AuthUser $authUser, PoPembelian $poPembelian): bool
    {
        return $authUser->can('Replicate:PoPembelian');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PoPembelian');
    }

}