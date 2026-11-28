<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class OperationalDatabaseDetails
{
    public function summary(User $actor, TenantDatabase $database): array
    {
        Gate::forUser($actor)->authorize('view', $database);
        app(TenantConnectionManager::class)->refreshSize($database);
        if (! Gate::forUser($actor)->allows('access-archived-data')) {
            return ['tables' => null];
        }

        $connection = DB::build(app(TenantConnectionFactory::class)->make($database));
        try {
            if ($database->driver === DatabaseDriver::MYSQL) {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $connection->transaction(function () use ($connection): array {
                $tables = [];
                foreach ($connection->getSchemaBuilder()->getTables() as $table) {
                    $tables[$table['name']] = $connection->table($table['name'])->count();
                }
                ksort($tables);

                return ['tables' => $tables];
            });
        } finally {
            $connection->disconnect();
        }
    }
}
