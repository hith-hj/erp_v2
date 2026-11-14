<?php

declare(strict_types=1);

use App\Actions\Materials\DeleteMaterial;
use App\Actions\Materials\SaveMaterial;
use App\Exceptions\StaleRecordException;
use App\Models\Central\Tenant;
use App\Models\Operational\Material;
use App\Models\Primary\ActivityLog;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The contracts OperationalModel promises to every ERP table.
 *
 * These are the behaviours that, once absent, only surface as silent data loss
 * in production — so each is asserted explicitly rather than inferred.
 */
uses(Tests\TestCase::class);

beforeEach(function () {
    // Real per-tenant databases, because the whole point of these tests is a
    // write that crosses connections: business row on `operational`, audit row
    // on `primary`. Two in-memory connections would not exercise that.
    $this->acme = Tenant::factory()->create();

    create_tenant_primary_database($this->acme);
    $this->operationalDatabaseRecord = create_operational_database($this->acme);

    $connections = app(TenantConnectionManager::class);
    $connections->initializeTenant($this->acme);
    $connections->initialize($this->operationalDatabaseRecord);

    app(TenantContext::class)->setTenant($this->acme);
    app(OperationalDatabaseContext::class)
        ->setOperationalDatabase($this->operationalDatabaseRecord);
});

afterEach(function () {
    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();
});

it('bumps the version on every save', function () {
    $material = Material::create(['name' => 'Bolt']);

    expect($material->version)->toBe(1);

    $material->update(['name' => 'Nut']);
    expect($material->version)->toBe(2);

    $material->update(['name' => 'Washer']);
    expect($material->version)->toBe(3);
});

it('automatically records the tenant creator before writing the creation audit', function () {
    $creator = create_tenant_user();
    $this->actingAs($creator, 'tenant');

    $material = Material::create(['name' => 'Attributed Bolt']);
    $entry = ActivityLog::query()->where('actionable_id', $material->id)->firstOrFail();

    expect($material->fresh()->created_by_user_id)->toBe($creator->id)
        ->and($entry->new_values['created_by_user_id'])->toBe($creator->id);
});

it('preserves an explicitly supplied creator for trusted code', function () {
    $creator = create_tenant_user('creator@acme.test');
    $importer = create_tenant_user('importer@acme.test');
    $this->actingAs($importer, 'tenant');

    $material = Material::create(['name' => 'Imported Bolt', 'created_by_user_id' => $creator->id]);

    expect($material->fresh()->created_by_user_id)->toBe($creator->id);
});

it('retains the original creator across edits and does not filter records by creator', function () {
    $creator = create_tenant_user('creator@acme.test');
    $editor = create_tenant_user('editor@acme.test');
    $this->actingAs($creator, 'tenant');
    $material = Material::create(['name' => 'Shared Bolt']);

    $this->actingAs($editor, 'tenant');
    expect(Material::query()->findOrFail($material->id)->created_by_user_id)->toBe($creator->id);
    $material->update(['name' => 'Shared Nut']);
    $other = Material::create(['name' => 'Editors Bolt']);

    expect($material->fresh()->created_by_user_id)->toBe($creator->id)
        ->and($other->fresh()->created_by_user_id)->toBe($editor->id)
        ->and(Material::query()->count())->toBe(2);
});

it('leaves system records unattributed without assigning a creator on later edits', function () {
    $material = Material::create(['name' => 'System Bolt']);
    expect($material->fresh()->created_by_user_id)->toBeNull();

    $this->actingAs(create_tenant_user(), 'tenant');
    $material->update(['name' => 'System Nut']);
    expect($material->fresh()->created_by_user_id)->toBeNull();
});

it('never records a central user as the operational creator', function () {
    $this->actingAs(create_central_user(), 'central');
    $material = Material::create(['name' => 'Central System Bolt']);

    expect($material->fresh()->created_by_user_id)->toBeNull();
});

it('rejects a save built on a stale version', function () {
    $material = Material::create(['name' => 'Bolt']);

    // Two users open the same row.
    $stale = Material::query()->findOrFail($material->id);
    expect($stale->version)->toBe(1);

    // The first one saves.
    $material->update(['name' => 'Bolt M8']);
    expect($material->version)->toBe(2);

    // The second one saves against the version they read, and is refused.
    expect(fn () => $stale->saveWithVersion(1))
        ->toThrow(StaleRecordException::class);
});

it('accepts a save built on the current version', function () {
    $material = Material::create(['name' => 'Bolt']);

    $material->saveWithVersion(1);

    expect($material->version)->toBe(2)
        ->and($material->fresh()->name)->toBe('Bolt');
});

it('rejects a writer that loses the race after checking the version', function () {
    $material = Material::create(['name' => 'Original']);
    $interleaved = false;
    $updated = 0;
    $saved = 0;

    Material::updating(function (Material $record) use ($material, &$interleaved): void {
        if ($record !== $material || $interleaved) {
            return;
        }

        $interleaved = true;
        // Interleave another committed write after saveWithVersion's initial
        // check but before its UPDATE, without sleeps or competing processes.
        DB::connection('operational')->table('materials')->where('id', $record->id)
            ->update(['name' => 'Concurrent writer', 'version' => 2]);
    });
    Material::updated(function () use (&$updated): void {
        $updated++;
    });
    Material::saved(function () use (&$saved): void {
        $saved++;
    });

    $material->name = 'Stale writer';

    expect(fn () => $material->saveWithVersion(1))->toThrow(StaleRecordException::class);

    expect($material->fresh()->name)->toBe('Concurrent writer')
        ->and($material->fresh()->version)->toBe(2)
        ->and(ActivityLog::query()->where('actionable_id', $material->id)->count())->toBe(1)
        ->and($updated)->toBe(0)
        ->and($saved)->toBe(0);

    // A rejected attempt must not leave the instance's version pinned.
    $material->refresh();
    $material->name = 'Retried';
    Material::transactional(fn () => $material->save());

    expect($material->fresh()->name)->toBe('Retried')
        ->and($material->fresh()->version)->toBe(3);
});

it('preserves audit diffs and model state after an atomic versioned save', function () {
    $material = Material::create(['name' => 'Original']);
    $material->name = 'Revised';

    Material::transactional(fn () => $material->saveWithVersion(1));

    $entry = ActivityLog::query()->where('actionable_id', $material->id)
        ->where('action_type', 'updated')->sole();

    expect($material->fresh()->name)->toBe('Revised')
        ->and($material->fresh()->version)->toBe(2)
        ->and($entry->old_values)->toBe(['name' => 'Original'])
        ->and($entry->new_values)->toBe(['name' => 'Revised'])
        ->and($material->isDirty())->toBeFalse()
        ->and($material->wasChanged('name'))->toBeTrue();
});

it('rejects a versioned save if the row is removed after the version check', function () {
    $material = Material::create(['name' => 'Original']);

    Material::updating(function (Material $record) use ($material): void {
        if ($record === $material) {
            DB::connection('operational')->table('materials')->where('id', $record->id)->delete();
        }
    });

    $material->name = 'Stale writer';

    expect(fn () => $material->saveWithVersion(1))->toThrow(StaleRecordException::class)
        ->and(Material::withTrashed()->whereKey($material->id)->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('actionable_id', $material->id)->count())->toBe(1);
});

it('soft deletes, and hides the row from normal queries', function () {
    $material = Material::create(['name' => 'Obsolete']);

    $material->delete();

    expect(Material::query()->find($material->id))->toBeNull()
        ->and(Material::withTrashed()->find($material->id))->not->toBeNull();

    $material->restore();

    expect(Material::query()->find($material->id))->not->toBeNull();
});

it('records an audit row for a created record', function () {
    Material::create(['name' => 'Bolt', 'description' => 'Hex head']);

    $entry = ActivityLog::query()->latest('created_at')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->action_type)->toBe('created')
        ->and($entry->actionable_id)->toBe(Material::query()->first()?->id)
        ->and($entry->new_values['name'])->toBe('Bolt');
});

it('records only the columns that actually changed', function () {
    $material = Material::create(['name' => 'Bolt', 'description' => 'Hex head']);

    $material->update(['name' => 'Nut']);

    $entry = ActivityLog::query()
        ->where('action_type', 'updated')
        ->latest('created_at')
        ->first();

    expect($entry)->not->toBeNull()
        // `description` did not move, so it must not appear at all.
        ->and($entry->new_values)->toHaveKey('name')
        ->and($entry->new_values)->not->toHaveKey('description')
        ->and($entry->old_values['name'])->toBe('Bolt')
        ->and($entry->new_values['name'])->toBe('Nut');
});

it('keeps version churn out of the audit payload', function () {
    $material = Material::create(['name' => 'Bolt']);
    $material->update(['name' => 'Nut']);

    $entry = ActivityLog::query()
        ->where('action_type', 'updated')
        ->latest('created_at')
        ->first();

    // version/updated_at move on every write and would be pure noise.
    expect($entry->new_values)->not->toHaveKey('version')
        ->and($entry->new_values)->not->toHaveKey('updated_at');
});

it('attributes the audit row to the operational database in scope', function () {
    Material::create(['name' => 'Bolt']);

    $entry = ActivityLog::query()->latest('created_at')->first();

    expect($entry->operational_database_ulid)
        ->toBe((string) operationalDatabase()?->id);
});

it('rolls the business write back when the audit write fails', function () {
    // Force the audit insert to fail *after* the business row is written.
    DB::connection('primary')->statement('DROP TABLE activity_log');

    expect(fn () => Material::transactional(
        fn () => Material::query()->create(['name' => 'Doomed']),
    ))->toThrow(QueryException::class);

    // The whole point: no business record survives without its audit row.
    expect(Material::query()->where('name', 'Doomed')->exists())->toBeFalse();
});

it('needs a transaction for that rollback guarantee to hold', function () {
    // The documented asymmetry: outside a transaction the business write is
    // already committed by the time the audit fails, so the write survives
    // without its audit row. `transactional()` is what closes this window.
    DB::connection('primary')->statement('DROP TABLE activity_log');

    expect(fn () => Material::query()->create(['name' => 'Unprotected']))
        ->toThrow(QueryException::class);

    expect(Material::query()->where('name', 'Unprotected')->exists())->toBeTrue();
});

it('rolls material creation back when auditing fails', function () {
    $actor = material_contract_actor($this);
    DB::connection('primary')->statement('DROP TABLE activity_log');

    expect(fn () => app(SaveMaterial::class)->handle($actor, ['name' => 'Unaudited']))
        ->toThrow(QueryException::class);

    expect(Material::withTrashed()->where('name', 'Unaudited')->exists())->toBeFalse();
});

it('rolls material updates back when auditing fails', function () {
    $actor = material_contract_actor($this);
    $material = app(SaveMaterial::class)->handle($actor, ['name' => 'Original']);
    DB::connection('primary')->statement('DROP TABLE activity_log');

    expect(fn () => app(SaveMaterial::class)->handle($actor, ['name' => 'Unaudited', 'version' => $material->version], $material->id))
        ->toThrow(QueryException::class);

    expect($material->fresh()->name)->toBe('Original')
        ->and($material->fresh()->version)->toBe($material->version);
});

it('rolls material deletion back when auditing fails', function () {
    $actor = material_contract_actor($this);
    $material = app(SaveMaterial::class)->handle($actor, ['name' => 'Retained']);
    DB::connection('primary')->statement('DROP TABLE activity_log');

    expect(fn () => app(DeleteMaterial::class)->handle($actor, $material->id, $material->version))
        ->toThrow(QueryException::class);

    expect($material->fresh())->not->toBeNull()
        ->and($material->fresh()->deleted_at)->toBeNull();
});

it('refuses to rewrite an existing audit row', function () {
    Material::create(['name' => 'Bolt']);

    $entry = ActivityLog::query()->firstOrFail();

    expect(fn () => $entry->update(['action_type' => 'tampered']))
        ->toThrow(LogicException::class);

    expect(fn () => $entry->delete())
        ->toThrow(LogicException::class);

    // Untouched.
    expect($entry->fresh()?->action_type)->toBe('created');
});

it('skips auditing when no tenant is resolved', function () {
    // Central/provisioning context: there is no tenant to attribute the write
    // to, so a null-actor audit row would be noise rather than history.
    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();

    expect(tenant())->toBeNull();

    Material::query()->create(['name' => 'System material']);

    expect(ActivityLog::query()->count())->toBe(0);
});

it('persists the record and audit when a domain listener fails', function () {
    Illuminate\Support\Facades\Event::listen(App\Events\OperationalRecordChanged::class, function () {
        throw new RuntimeException('Projection unavailable');
    });
    $material = Material::transactional(fn () => Material::create(['name' => 'Durable']));
    expect($material->fresh()->name)->toBe('Durable')
        ->and(ActivityLog::where('actionable_id', $material->id)->exists())->toBeTrue();
});

it('continues domain delivery when cache invalidation fails', function () {
    $cache = Mockery::mock(Illuminate\Cache\CacheManager::class);
    $cache->shouldReceive('forgetDriver')->andReturnSelf();
    $cache->shouldReceive('store')->once()->andThrow(new RuntimeException('Cache unavailable'));
    $this->instance(App\Services\Tenancy\TenantAwareCacheManager::class, new App\Services\Tenancy\TenantAwareCacheManager(
        app('config'), $cache, app(TenantContext::class), app(OperationalDatabaseContext::class),
    ));
    $delivered = false;
    Illuminate\Support\Facades\Event::listen(App\Events\OperationalRecordChanged::class, function () use (&$delivered) {
        $delivered = true;
    });
    $material = Material::transactional(fn () => Material::create(['name' => 'Cache outage']));
    expect($material->fresh()->name)->toBe('Cache outage')->and($delivered)->toBeTrue();
});

function material_contract_actor(Tests\TestCase $test): App\Models\Primary\User
{
    tenant()->update(['status' => App\Enums\TenantStatus::ACTIVE]);
    app(App\Services\Plans\SubscriptionManager::class)->assign(tenant(), App\Models\Central\Plan::factory()->create());
    $test->seed(Database\Seeders\Primary\RbacSeeder::class);
    $actor = create_tenant_user();
    $actor->roles()->attach(App\Models\Primary\Role::where('name', 'admin')->sole());
    grant_operational_database_access($actor, operationalDatabase());
    $test->actingAs($actor, 'tenant');

    return $actor;
}
