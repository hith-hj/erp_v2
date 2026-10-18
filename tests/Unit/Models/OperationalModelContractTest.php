<?php

declare(strict_types=1);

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
