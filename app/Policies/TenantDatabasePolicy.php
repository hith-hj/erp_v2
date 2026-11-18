<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use Illuminate\Contracts\Auth\Authenticatable;

final class TenantDatabasePolicy
{
    public function view(Authenticatable $user, TenantDatabase $database): bool
    {
        return $this->allows($user, 'databases.view')
            && $user instanceof User
            && tenant()?->id === $database->tenant_id
            && $database->type === DatabaseType::OPERATIONAL
            && $user->databases()->where('tenant_database_id', $database->id)->exists()
            && ($database->status === DatabaseStatus::ACTIVE
                || ($database->status === DatabaseStatus::ARCHIVED && $user->hasRole('admin')));
    }

    public function updateAccess(Authenticatable $user, TenantDatabase $database): bool
    {
        return $this->allows($user, 'databases.manage-access')
            && tenant()?->id === $database->tenant_id
            && $database->type === DatabaseType::OPERATIONAL;
    }

    public function select(Authenticatable $user, TenantDatabase $database): bool
    {
        return $this->allows($user, 'databases.select') && $this->access($user, $database);
    }

    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'databases.view');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'databases.create');
    }

    public function copy(Authenticatable $user): bool
    {
        return $this->allows($user, 'databases.copy');
    }

    public function selectAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'databases.select');
    }

    public function manageAccess(Authenticatable $user): bool
    {
        return $this->allows($user, 'databases.manage-access');
    }

    public function access(Authenticatable $user, TenantDatabase $database): bool
    {
        return $user instanceof User
            && tenant()?->id === $database->tenant_id
            && $database->type === DatabaseType::OPERATIONAL
            && $database->status === DatabaseStatus::ACTIVE
            && $user->canAccessDatabase($database);
    }

    private function allows(Authenticatable $user, string $ability): bool
    {
        return $user instanceof User && $user->is_active && ! $user->trashed()
            && ($user->hasRole('admin') || $user->hasPermission($ability));
    }
}
