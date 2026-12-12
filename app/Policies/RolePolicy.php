<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    private function canManageRoles(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('ADMIN');
    }

    public function viewAny(User $user): bool
    {
        return $this->canManageRoles($user);
    }

    public function view(User $user, Role $role): bool
    {
        return $this->canManageRoles($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageRoles($user);
    }

    public function update(User $user, Role $role): bool
    {
        return $this->canManageRoles($user);
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->canManageRoles($user) && ! $role->is_system;
    }
}
