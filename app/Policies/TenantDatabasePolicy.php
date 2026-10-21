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
    public function manage(Authenticatable $user): bool
    {
        return $user instanceof User && $user->is_active && ! $user->trashed()
            && ($user->hasRole('admin') || $user->hasPermission('databases.manage'));
    }

    public function updateAccess(Authenticatable $user, TenantDatabase $database): bool
    {
        return $this->manage($user)
            && tenant()?->id === $database->tenant_id
            && $database->type === DatabaseType::OPERATIONAL;
    }

    public function select(Authenticatable $user, TenantDatabase $database): bool
    {
        return $this->manage($user) && $this->access($user, $database);
    }

    public function access(Authenticatable $user, TenantDatabase $database): bool
    {
        return $user instanceof User
            && tenant()?->id === $database->tenant_id
            && $database->type === DatabaseType::OPERATIONAL
            && $database->status === DatabaseStatus::ACTIVE
            && $user->canAccessDatabase($database);
    }
}
