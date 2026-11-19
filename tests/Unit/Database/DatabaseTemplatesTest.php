<?php

declare(strict_types=1);

use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Services\Database\DatabaseMigrator;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseTemplates;

uses(Tests\TestCase::class);

it('gives fixture copies independent data and schemas while preserving migration history', function () {
    $tenant = Tenant::factory()->create();
    $first = create_operational_database($tenant);
    $pdo = DB::connection('operational')->getPdo();
    $history = $pdo->query('SELECT count(*) FROM migrations')->fetchColumn();
    $pdo->exec('CREATE TABLE fixture_only (id INTEGER PRIMARY KEY)');
    $pdo->exec('INSERT INTO fixture_only VALUES (1)');

    $second = create_operational_database($tenant, ['is_default' => false]);
    $copy = DB::connection('operational')->getPdo();
    expect($second->path)->not->toBe($first->path)
        ->and($copy->query("SELECT count(*) FROM sqlite_master WHERE name = 'fixture_only'")->fetchColumn())->toBe(0)
        ->and($copy->query('SELECT count(*) FROM migrations')->fetchColumn())->toBe($history)
        ->and($copy->query('PRAGMA foreign_keys')->fetchColumn())->toBe(1)
        ->and($copy->query('PRAGMA foreign_key_check')->fetchAll())->toBe([])
        ->and($copy->query("SELECT count(*) FROM sqlite_master WHERE type = 'index'")->fetchColumn())->toBeGreaterThan(0)
        ->and($pdo->query('SELECT count(*) FROM fixture_only')->fetchColumn())->toBe(1);
    unset($pdo, $copy);
});

it('keeps empty fixtures available for real migration tests and rejects overwriting populated databases', function () {
    $database = create_tenant_sqlite_database(Tenant::factory()->create(), DatabaseType::OPERATIONAL);
    expect(filesize($database->path))->toBe(0);
    app(DatabaseMigrator::class)->migrate($database);
    expect(DB::connection('operational')->getSchemaBuilder()->hasTable('materials'))->toBeTrue();
    expect(fn () => DatabaseTemplates::copyTo('operational', $database->path))->toThrow(RuntimeException::class);
    expect(fn () => DatabaseTemplates::restore('central', 'central'))->toThrow(RuntimeException::class);
});
