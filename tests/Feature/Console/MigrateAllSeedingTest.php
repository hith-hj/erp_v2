<?php

declare(strict_types=1);

use App\Enums\DatabaseType;
use App\Services\Database\TenantConnectionFactory;
use Illuminate\Database\Seeder;

it('only runs seeders when explicitly requested and never during a dry run', function (bool $seed, bool $dryRun) {
    $tenant = create_tenant_with_domain('schema-update.localhost');
    create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY);
    create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL);
    $factory = app(TenantConnectionFactory::class);
    $seeders = array_merge([Database\Seeders\DatabaseSeeder::class], $factory->seedersFor(DatabaseType::PRIMARY), $factory->seedersFor(DatabaseType::OPERATIONAL));
    $tracker = (object) ['calls' => []];
    foreach ($seeders as $seeder) {
        $this->app->bind($seeder, fn () => new class($tracker, $seeder) extends Seeder
        {
            public function __construct(private object $tracker, private string $name) {}

            public function run(): void
            {
                $this->tracker->calls[] = $this->name;
            }
        });
    }
    $this->artisan('tenancy:migrate-all', ['--tenant' => $tenant->id, '--seed' => $seed, '--dry-run' => $dryRun])->assertSuccessful();
    expect($tracker->calls)->toEqualCanonicalizing($seed && ! $dryRun ? $seeders : []);
})->with([
    'schema changes only by default' => [false, false],
    'explicit seeding across all scopes' => [true, false],
    'preview does not seed' => [true, true],
]);
