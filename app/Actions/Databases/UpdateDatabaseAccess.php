<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Models\Central\TenantDatabase;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Models\Primary\UserDatabaseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class UpdateDatabaseAccess
{
    /**
     * @param  array<int, string>  $userIds
     * @param  array<int, string>|null  $scope  Users shown on the edited page; null replaces all grants.
     */
    public function handle(User $actor, TenantDatabase $database, array $userIds, ?array $scope = null): void
    {
        Gate::forUser($actor)->authorize('updateAccess', $database);
        $userIds = array_values(array_unique($userIds));

        DB::connection('primary')->transaction(function () use ($database, $userIds, $scope): void {
            // Serialize grant replacement for this tenant, including empty sets.
            Role::query()->where('name', 'admin')->lockForUpdate()->firstOrFail();

            if (User::query()->whereIn('id', $userIds)->count() !== count($userIds)) {
                throw ValidationException::withMessages(['users' => 'Select users from this tenant only.']);
            }

            if ($scope !== null && array_diff($userIds, $scope) !== []) {
                throw ValidationException::withMessages(['users' => 'Select users on the current page only.']);
            }

            UserDatabaseAccess::query()->where('tenant_database_id', $database->id)
                ->when($scope !== null, fn ($query) => $query->whereIn('user_id', $scope))
                ->whereNotIn('user_id', $userIds)->delete();

            foreach ($userIds as $userId) {
                UserDatabaseAccess::firstOrCreate([
                    'tenant_database_id' => $database->id,
                    'user_id' => $userId,
                ]);
            }
        });
    }
}
