<?php

declare(strict_types=1);

namespace App\Services\Tenants;

use App\Models\Central\Tenant;
use App\Models\Central\User as CentralUser;
use App\Models\Primary\User;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\TenantSessionManager;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class TenantAdminManager
{
    public function __construct(private TenantConnectionManager $connections, private TenantSessionManager $sessions) {}

    public function list(Tenant $tenant): Collection
    {
        return $this->withinTenant($tenant, fn () => User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->orderBy('name')->get(['id', 'name', 'email']));
    }

    public function update(Tenant $tenant, string $adminId, array $attributes, CentralUser $operator): void
    {
        $this->withinTenant($tenant, function () use ($tenant, $adminId, $attributes, $operator): void {
            DB::connection('primary')->transaction(function () use ($tenant, $adminId, $attributes, $operator): void {
                $admin = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
                    ->whereKey($adminId)->lockForUpdate()->firstOrFail();
                Validator::make($attributes, [
                    'email' => [Rule::unique('primary.users', 'email')->ignore($admin->id)],
                ])->validate();

                $before = $admin->only(['name', 'email']);
                $passwordChanged = filled($attributes['password'] ?? null);
                $admin->fill(['name' => $attributes['name'], 'email' => $attributes['email']]);
                if ($passwordChanged) {
                    $admin->password = $attributes['password'];
                    $admin->remember_token = Str::random(60);
                }
                $admin->save();

                // The central operator ID is explicitly labelled, never confused
                // with a primary user ID. Passwords and tokens are never logged.
                Log::notice('Tenant administrator updated by central operator.', [
                    'tenant_id' => $tenant->id,
                    'tenant_admin_id' => $admin->id,
                    'central_operator_id' => $operator->id,
                    'before' => $before,
                    'after' => $admin->only(['name', 'email']),
                    'password_changed' => $passwordChanged,
                ]);
            });

            if (filled($attributes['password'] ?? null)) {
                $this->sessions->revokeFor($tenant);
            }
        });
    }

    private function withinTenant(Tenant $tenant, Closure $work): mixed
    {
        $previous = config('database.connections.primary');
        try {
            $this->connections->initializeTenant($tenant);

            return $work();
        } finally {
            DB::purge('primary');
            config(['database.connections.primary' => $previous]);
        }
    }
}
