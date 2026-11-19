<?php

declare(strict_types=1);

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Central\User as CentralUser;
use App\Models\Primary\User as PrimaryUser;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Database\TenantConnectionManager;
use App\Services\Plans\SubscriptionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\DatabaseTemplates;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Tenancy test helpers
|--------------------------------------------------------------------------
|
| Shared helpers for the multi-database tenancy test-suite (Phases 6–9+).
|
*/

if (! function_exists('tenancy_probe_route')) {
    /**
     * Register a throw-away route that reports the resolved tenancy state, so
     * individual middleware can be exercised in isolation.
     *
     * @param  array<int, string>  $middleware
     */
    function tenancy_probe_route(array $middleware, string $uri = '/_tenancy-probe', array $payload = []): string
    {
        Route::middleware($middleware)->get($uri, fn () => response()->json([
            'tenant' => tenant()?->id,
            'tenant_user' => Auth::guard('tenant')->user()?->getAuthIdentifier(),
            'resolved_operational_database' => operationalDatabase()?->id,
            'validated_operational_database' => request()->attributes->get(RequireOperationalDatabase::OPERATIONAL_DATABASE_ATTRIBUTE)?->id,
            'session_operational_database' => session(RequireOperationalDatabase::SESSION_KEY),
            'primary_database' => config('database.connections.primary.database'),
            'operational_database' => config('database.connections.operational.database'),
            'session_table' => config('session.table'),
            'session_connection' => config('session.connection'),
            ...$payload,
        ]));

        return $uri;
    }
}

if (! function_exists('create_tenant_with_domain')) {
    /**
     * Create a tenant (active by default, so tenant middleware actually serves
     * it) together with its primary domain.
     *
     * Subscribes the tenant to a fresh plan unless told otherwise, because a
     * tenant with no subscription fails closed and most tests here are not
     * about that. Pass `'plan' => $plan` to control the limits, or
     * `'plan' => false` for a deliberately unsubscribed tenant.
     *
     * @param  array{plan?: Plan|string|false}  $overrides
     */
    function create_tenant_with_domain(string $host, array $overrides = []): Tenant
    {
        // Not a column: `tenants` has no `plan` field. `false` opts out.
        $plan = array_key_exists('plan', $overrides) ? $overrides['plan'] : null;
        unset($overrides['plan']);

        $tenant = Tenant::factory()->create(array_merge([
            'status' => TenantStatus::ACTIVE,
        ], $overrides));

        $tenant->domains()->create([
            'domain' => normalize_host($host),
            'is_primary' => true,
        ]);

        if ($plan !== false) {
            app(SubscriptionManager::class)->assign(
                $tenant,
                match (true) {
                    $plan instanceof Plan => $plan,
                    is_string($plan) => Plan::query()->findOrFail($plan),
                    default => Plan::factory()->create(),
                },
            );
        }

        return $tenant->fresh();
    }
}

if (! function_exists('create_tenant_on_plan')) {
    /**
     * A tenant bound to a freshly built plan with the given limits.
     *
     * The common case in the limit tests: build a plan and a subscribed tenant
     * in one call.
     *
     * @param  array<string, int|float>  $limits
     */
    function create_tenant_on_plan(string $host, array $limits = [], string $status = 'active'): Tenant
    {
        $plan = Plan::factory()->create(['limits_json' => $limits]);

        return create_tenant_with_domain($host, [
            'status' => $status,
            'plan' => $plan,
        ]);
    }
}

if (! function_exists('create_tenant_sqlite_database')) {
    /**
     * Create a real SQLite file (under the test tenant storage root) plus the
     * matching central registry record for a tenant database.
     *
     * @param  array<string, mixed>  $overrides
     */
    function create_tenant_sqlite_database(Tenant $tenant, DatabaseType $type, array $overrides = []): TenantDatabase
    {
        $db = TenantDatabase::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => $type->value.'-'.Str::lower(Str::random(8)),
            'type' => $type,
            'driver' => DatabaseDriver::SQLITE,
            'status' => DatabaseStatus::ACTIVE,
        ], $overrides));

        $directory = tenants_storage_path((string) $tenant->id);
        File::ensureDirectoryExists($directory);

        $path = $directory.DIRECTORY_SEPARATOR.$db->id.'.sqlite';
        File::put($path, '');

        $db->update(['path' => $path]);

        return $db->refresh();
    }
}

if (! function_exists('create_tenant_primary_database')) {
    /**
     * Create a working (migrated) tenant primary database backed by SQLite.
     *
     * @param  array<string, mixed>  $overrides
     */
    function create_tenant_primary_database(Tenant $tenant, array $overrides = []): TenantDatabase
    {
        $db = create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY, $overrides);

        DatabaseTemplates::copyTo($db->type->value, $db->path);
        app(TenantConnectionManager::class)->configure($db);

        return $db->refresh();
    }
}

if (! function_exists('create_operational_database')) {
    /**
     * Create a migrated operational SQLite operational database for a tenant.
     *
     * @param  array<string, mixed>  $overrides
     */
    function create_operational_database(Tenant $tenant, array $overrides = []): TenantDatabase
    {
        $db = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, array_merge([
            'is_default' => true,
        ], $overrides));

        // A non-active operational database cannot be initialised — and must not be
        // migrated, exactly like in production.
        if ($db->status === DatabaseStatus::ACTIVE) {
            DatabaseTemplates::copyTo($db->type->value, $db->path);
            app(TenantConnectionManager::class)->configure($db);
        }

        return $db->refresh();
    }
}

if (! function_exists('create_tenant_user')) {
    /**
     * Create a user inside the (already configured) tenant primary database.
     *
     * @param  array<string, mixed>  $overrides
     */
    function create_tenant_user(string $email = 'admin@acme.test', array $overrides = []): PrimaryUser
    {
        return PrimaryUser::create(array_merge([
            'name' => 'Tenant Admin',
            'email' => $email,
            'password' => 'password',
        ], $overrides));
    }
}

if (! function_exists('create_central_user')) {
    /**
     * Create a central admin user in the central registry.
     *
     * @param  array<string, mixed>  $overrides
     */
    function create_central_user(string $email = 'admin@admin.localhost', array $overrides = []): CentralUser
    {
        return CentralUser::create(array_merge([
            'name' => 'Central Admin',
            'email' => $email,
            'password' => Hash::make('password'),
        ], $overrides));
    }
}

if (! function_exists('create_tenant_session')) {
    /**
     * Record a live tenant session row for the given tenant.
     *
     * Written straight into the *tenant* session table rather than through the
     * session handler, so a test can build the rows it needs without depending
     * on the session context the current request (or the lack of one) happens
     * to have selected.
     */
    function create_tenant_session(string $id, Tenant $tenant): void
    {
        DB::connection((string) config('session.connections.tenant'))
            ->table((string) config('session.tables.tenant'))
            ->insert([
                'id' => $id,
                'tenant_id' => $tenant->id,
                'user_id' => null,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => 'payload',
                'last_activity' => now()->getTimestamp(),
            ]);
    }
}

if (! function_exists('grant_operational_database_access')) {
    /**
     * Grant a tenant user access to an operational database.
     */
    function grant_operational_database_access(PrimaryUser $user, TenantDatabase $operationalDatabase): UserDatabaseAccess
    {
        return UserDatabaseAccess::create([
            'user_id' => $user->id,
            'tenant_database_id' => $operationalDatabase->id,
        ]);
    }
}

/** Explicit behavioral fixture; independent of the system's starter roles. */
function fixture_role(string $name, array $permissions = []): App\Models\Primary\Role
{
    $role = App\Models\Primary\Role::firstOrCreate(['name' => $name]);
    $ids = array_map(fn (string $permission) => App\Models\Primary\Permission::firstOrCreate(['name' => $permission])->id, $permissions);
    $role->permissions()->sync($ids);

    return $role;
}
