<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Primary\User;
use Illuminate\Contracts\Auth\Authenticatable;

final class MaterialPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasPermission('materials.view');
    }

    public function view(Authenticatable $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasPermission('materials.create');
    }

    public function update(Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasPermission('materials.update');
    }

    public function delete(Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasPermission('materials.delete');
    }
}
