<?php

declare(strict_types=1);

use App\Models\Primary\User as TenantUser;
use App\Providers\TelescopeServiceProvider as CentralTelescopeServiceProvider;
use App\Services\Monitoring\TelescopeQueryWatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeServiceProvider;
use Laravel\Telescope\Watchers\RequestWatcher;

it('stores Telescope entries separately and restricts its dashboard and API to Central admins', function () {
    $database = $this->tenantStorageRoot().'/telescope.sqlite';
    $filters = Telescope::$filterUsing;
    config([
        'database.connections.telescope.database' => $database,
        'telescope.enabled' => true,
        'telescope.watchers' => array_intersect_key(config('telescope.watchers'), array_flip([RequestWatcher::class, TelescopeQueryWatcher::class])),
    ]);

    try {
        $this->artisan('telescope:setup')->assertSuccessful();
        $this->artisan('telescope:setup')->assertSuccessful();
        expect($database)->toBeFile()
            ->and(Schema::connection('telescope')->hasTable('telescope_entries'))->toBeTrue()
            ->and(Schema::connection('central')->hasTable('telescope_entries'))->toBeFalse();

        // Register the actual package routes with recording disabled for the test harness.
        $this->app->getProvider(TelescopeServiceProvider::class)->boot();
        $this->app->getProvider(CentralTelescopeServiceProvider::class)->boot();
        Telescope::stopRecording();

        $central = 'http://'.central_host();
        $api = '/telescope/telescope-api/requests';
        $this->get($central.'/telescope')->assertRedirect('/login');
        $this->postJson($central.$api)->assertUnauthorized();

        $this->actingAs(new TenantUser, 'tenant');
        $this->get($central.'/telescope')->assertRedirect('/login');
        $this->postJson($central.$api)->assertUnauthorized();

        $this->actingAs(create_central_user(), 'central');
        $this->get('http://tenant.localhost/telescope')->assertNotFound();
        $this->postJson('http://tenant.localhost'.$api)->assertNotFound();
        $this->get($central.'/telescope')->assertOk()->assertViewIs('telescope::layout');
        $this->postJson($central.$api)->assertOk()->assertJsonStructure(['entries']);

        Route::post('/telescope-recording-fixture', function () {
            DB::connection('central')->selectOne('select ? as sample', ['private-sql-binding']);

            return response()->json(['secret' => 'private-response-body']);
        });
        Telescope::startRecording(false);
        $this->postJson($central.'/telescope-recording-fixture?secret=private-query-string', ['secret' => 'private-request-body'])->assertOk();

        $entries = DB::connection('telescope')->table('telescope_entries');
        $request = json_decode((clone $entries)->where('type', EntryType::REQUEST)->value('content'), true, flags: JSON_THROW_ON_ERROR);
        expect($request['uri'])->toBe('/telescope-recording-fixture')
            ->and($request['payload'])->toBeEmpty()
            ->and($request['response'])->toBeEmpty()
            ->and($entries->where('type', EntryType::QUERY)->pluck('content')->implode(' '))
            ->toContain('select ? as sample')->not->toContain('private-sql-binding');
    } finally {
        Telescope::stopRecording();
        Telescope::$filterUsing = $filters;
        DB::purge('telescope');
    }
});
