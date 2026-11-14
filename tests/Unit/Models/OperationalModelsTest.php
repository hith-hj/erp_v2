<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 6 — Operational Schema & Models (Tests)
|--------------------------------------------------------------------------
*/

use App\Models\Operational\Material;
use Database\Seeders\Operational\MaterialSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

beforeEach(function () {
    // Point the dynamic `operational` connection at its own in-memory SQLite
    // database and run the operational migrations against it.
    config()->set('database.connections.operational', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
        'busy_timeout' => 5000,
        'journal_mode' => null,
        'synchronous' => null,
        'transaction_mode' => 'DEFERRED',
    ]);

    Artisan::call('migrate', [
        '--database' => 'operational',
        '--path' => ['database/migrations/operational'],
        '--force' => true,
    ]);
});

/**
 * Column definitions for the operational materials table.
 *
 * @return array<string, array{type: string, notnull: int}>
 */
function materials_table_columns(): array
{
    $columns = [];

    foreach (DB::connection('operational')->select('PRAGMA table_info(materials)') as $column) {
        $columns[(string) $column->name] = [
            'type' => mb_strtolower((string) $column->type),
            'notnull' => (int) $column->notnull,
        ];
    }

    return $columns;
}

it('creates the materials table on the operational connection', function () {
    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue()
        ->and(Schema::connection('central')->hasTable('materials'))->toBeFalse()
        ->and(Schema::connection('primary')->hasTable('materials'))->toBeFalse();
});

it('uses portable column types shared by sqlite and mysql', function () {
    $columns = materials_table_columns();

    expect(array_keys($columns))->toBe([
        'id',
        'name',
        'description',
        'type',
        'is_active',
        'parent_id',
        'created_by_user_id',
        'created_at',
        'updated_at',
        // Required by OperationalModel: soft deletes and optimistic locking.
        // Every operational table must carry both.
        'deleted_at',
        'version',
    ]);

    // ulid() maps to a 26-char primary key on both drivers.
    expect($columns['id']['type'])->toContain('varchar')
        ->and($columns['id']['notnull'])->toBe(1)
        ->and($columns['name']['type'])->toContain('varchar')
        ->and($columns['description']['type'])->toContain('text')
        ->and($columns['description']['notnull'])->toBe(0)
        ->and($columns['type']['notnull'])->toBe(1)
        ->and($columns['is_active']['notnull'])->toBe(1)
        ->and($columns['parent_id']['notnull'])->toBe(0)
        ->and($columns['created_by_user_id']['notnull'])->toBe(0);
});

it('binds the Material model to the operational connection', function () {
    expect((new Material)->getConnectionName())->toBe('operational')
        ->and((new Material)->getTable())->toBe('materials');
});

it('creates, reads back and updates a material with a ulid key', function () {
    $material = Material::create([
        'name' => 'Steel Plate',
        'description' => 'Hot-rolled steel plate, 5 mm',
        'created_by_user_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ]);

    expect(Str::isUlid($material->id))->toBeTrue()
        ->and($material->id)->toHaveLength(26)
        ->and($material->created_at)->not->toBeNull();

    $fresh = Material::find($material->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->name)->toBe('Steel Plate')
        ->and($fresh->created_by_user_id)->toBe('01ARZ3NDEKTSV4RRFFQ69G5FAV');

    $fresh->update(['name' => 'Steel Plate XL']);

    expect(Material::find($material->id)->name)->toBe('Steel Plate XL');
});

it('allows a material without a description', function () {
    $material = Material::create(['name' => 'Unnamed Stock']);

    expect($material->fresh()->description)->toBeNull();
});

it('treats created_by_user_id as a logical reference with no foreign key', function () {
    // An arbitrary ULID that does not exist in primary.users must be accepted.
    Material::create([
        'name' => 'Copper Wire',
        'created_by_user_id' => (string) Str::ulid(),
    ]);

    expect(Material::count())->toBe(1)
        ->and(DB::connection('operational')->select('PRAGMA foreign_key_list(materials)'))->toBeEmpty();
});

it('builds materials through the operational factory', function () {
    $materials = Material::factory()->count(3)->create();

    expect($materials)->toHaveCount(3)
        ->and(Material::count())->toBe(3)
        ->and($materials->first()->created_by_user_id)->toHaveLength(26);
});

it('seeds sample materials through the operational seeder', function () {
    Artisan::call('db:seed', [
        '--class' => MaterialSeeder::class,
        '--database' => 'operational',
        '--force' => true,
    ]);

    expect(Material::count())->toBe(3)
        ->and(Material::where('name', 'Steel Plate')->exists())->toBeTrue()
        ->and(Material::where('name', 'Aluminium Sheet')->exists())->toBeTrue()
        ->and(Material::where('name', 'Copper Wire')->exists())->toBeTrue();

    // The seeder is idempotent: re-running must not duplicate sample rows.
    Artisan::call('db:seed', [
        '--class' => MaterialSeeder::class,
        '--database' => 'operational',
        '--force' => true,
    ]);

    expect(Material::count())->toBe(3);
});
