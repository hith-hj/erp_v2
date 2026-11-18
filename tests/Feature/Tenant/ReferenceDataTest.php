<?php

declare(strict_types=1);

use App\Actions\ReferenceData\SaveReferenceRecord;
use App\Enums\ReferenceResource;
use App\Models\Operational\AccountType;
use App\Models\Operational\Currency;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerType;
use App\Models\Operational\Unit;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\OperationalCopyCatalog;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('reference.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    grant_operational_database_access($this->user, $this->database);
    $this->actingAs($this->user, 'tenant');
    $this->base = 'http://reference.localhost';
    $this->openReferenceContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
});

it('supports reference CRUD with optimistic edits and archived code reservation', function (string $resource, string $model, array $payload) {
    $this->get($this->base.'/'.$resource)->assertOk();
    $this->get($this->base.'/'.$resource.'/create')->assertOk();
    $this->post($this->base.'/'.$resource, $payload)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $record = $model::query()->firstOrFail();
    $id = $record->id;
    expect(Str::isUlid($id))->toBeTrue();
    $this->get($this->base.'/'.$resource.'/'.$id)->assertOk();
    $this->get($this->base.'/'.$resource.'/'.$id.'/edit')->assertOk();
    $this->put($this->base.'/'.$resource.'/'.$id, array_replace($payload, ['name' => 'Updated', 'version' => 1]))
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->put($this->base.'/'.$resource.'/'.$id, array_replace($payload, ['name' => 'Stale', 'version' => 1]))->assertStatus(409);
    ($this->openReferenceContext)();
    expect($model::findOrFail($id)->name)->toBe('Updated');
    if ($resource !== 'currencies') {
        $this->delete($this->base.'/'.$resource.'/'.$id, ['version' => 2])->assertRedirect()->assertSessionHasNoErrors();
        ($this->openReferenceContext)();
        expect($model::find($id))->toBeNull()->and($model::withTrashed()->findOrFail($id)->trashed())->toBeTrue();
    }
})->with([
    ['units', Unit::class, ['name' => 'Kilogram', 'code' => 'KG']],
    ['account-types', AccountType::class, ['name' => 'Operating']],
    ['expenses', App\Models\Operational\Expense::class, ['name' => 'Electricity']],
    ['partner-types', PartnerType::class, ['name' => 'Customer', 'code' => 'CUSTOMER']],
    ['currencies', Currency::class, ['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']],
]);

it('saves multiple partner types and typed details atomically', function () {
    ($this->openReferenceContext)();
    $customer = PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $vendor = PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $data = ['name' => 'Shared company', 'code' => 'P001', 'is_active' => true,
        'type_ids' => [$customer->id, $vendor->id],
        'details' => ['first_name' => 'Sam', 'last_name' => 'Doe', 'phone' => '+963 00123', 'email' => null, 'notes' => '<script>unsafe</script>']];
    $this->post($this->base.'/partners', $data + ['created_by_user_id' => (string) Str::ulid()])
        ->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $partner = Partner::with(['types', 'details'])->sole();
    expect($partner->types)->toHaveCount(2)->and($partner->details->phone)->toBe('+963 00123')
        ->and($partner->created_by_user_id)->toBe($this->user->id);
    $this->get($this->base.'/partners/'.$partner->id)->assertOk()->assertSee('&lt;script&gt;unsafe&lt;/script&gt;', false)
        ->assertDontSee('<script>unsafe</script>', false);
    $this->get($this->base.'/partners?type='.$customer->id)->assertOk()->assertSee('Shared company');
    $this->put($this->base.'/partners/'.$partner->id, array_replace($data, ['version' => 1, 'type_ids' => [$customer->id], 'details' => ['phone' => '0044']]))
        ->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    expect($partner->fresh()->types)->toHaveCount(1)->and($partner->fresh()->details->first_name)->toBeNull();
    $this->delete($this->base.'/partner-types/'.$customer->id, ['version' => 1])->assertSessionHasErrors('record');
});

it('separates expense catalogue permissions and protects direct calls', function () {
    ($this->openReferenceContext)();
    $expense = App\Models\Operational\Expense::create(['name' => 'Rent']);
    $this->user->roles()->detach();
    $this->user->permissions()->sync([Permission::where('name', 'account-types.*')->sole()->id]);
    $this->get($this->base.'/expenses')->assertForbidden();
    ($this->openReferenceContext)();
    expect(fn () => app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::EXPENSES, ['name' => 'Wages']))
        ->toThrow(AuthorizationException::class);
    $this->user->permissions()->sync([Permission::where('name', 'expenses.view')->sole()->id]);
    $this->user->unsetRelations();
    $this->get($this->base.'/expenses')->assertOk()->assertSee('Rent')->assertDontSee($this->base.'/expenses/create', false);
    $this->post($this->base.'/expenses', ['name' => 'Wages'])->assertForbidden();
    $this->put($this->base.'/expenses/'.$expense->id, ['name' => 'Changed', 'version' => 1])->assertForbidden();
    $this->delete($this->base.'/expenses/'.$expense->id, ['version' => 1])->assertForbidden();
    ($this->openReferenceContext)();
    $this->user->permissions()->sync([Permission::where('name', 'expenses.create')->sole()->id]);
    $this->user->unsetRelations();
    $this->get($this->base.'/expenses')->assertOk();
    $this->post($this->base.'/expenses', ['name' => 'Wages'])->assertRedirect()->assertSessionHasNoErrors();
});

it('reserves archived expense names and ignores financial and audit attributes', function () {
    $this->post($this->base.'/expenses', ['name' => '<script>Rent</script>', 'amount' => '999', 'version' => 99,
        'created_by_user_id' => (string) Str::ulid()])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $expense = App\Models\Operational\Expense::sole();
    expect($expense->created_by_user_id)->toBe($this->user->id)->and($expense->version)->toBe(1);
    $this->get($this->base.'/expenses/'.$expense->id)->assertOk()->assertSee('&lt;script&gt;Rent&lt;/script&gt;', false)
        ->assertDontSee('<script>Rent</script>', false);
    $this->delete($this->base.'/expenses/'.$expense->id, ['version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/expenses', ['name' => '<script>Rent</script>'])->assertSessionHasErrors('name');
    $this->get($this->base.'/expenses?sort=code')->assertSessionHasErrors('sort');
});

it('denies expense writes after database access is revoked', function () {
    ($this->openReferenceContext)();
    $this->user->databases()->where('tenant_database_id', $this->database->id)->delete();
    expect(fn () => app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::EXPENSES, ['name' => 'Rent']))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('copies the expense catalogue into an isolated destination', function () {
    ($this->openReferenceContext)();
    $expense = app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::EXPENSES, ['name' => 'Rent']);
    $this->post($this->base.'/databases', ['name' => 'Expense copy', 'driver' => 'sqlite', 'copy_mode' => 'include',
        'copy_source' => $this->database->id, 'copy_tables' => ['expenses']])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Expense copy')->sole();
    app(TenantConnectionManager::class)->initialize($target);
    expect(App\Models\Operational\Expense::findOrFail($expense->id)->name)->toBe('Rent');
});

it('rejects invalid partner references without partial records', function () {
    $this->post($this->base.'/partners', ['name' => 'Invalid', 'code' => 'BAD', 'is_active' => true,
        'type_ids' => [(string) Str::ulid()], 'details' => ['email' => 'invalid']])
        ->assertSessionHasErrors(['type_ids.0', 'details.email']);
    ($this->openReferenceContext)();
    expect(Partner::count())->toBe(0);
});

it('keeps currency defaults unique and requires complete versioned replacement rates', function () {
    $this->post($this->base.'/currencies', ['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '2'])->assertSessionHasErrors('rate_to_default');
    $this->post($this->base.'/currencies', ['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->base.'/currencies', ['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '1.05'])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $usd = Currency::where('code', 'USD')->firstOrFail();
    $eur = Currency::where('code', 'EUR')->firstOrFail();
    $this->delete($this->base.'/currencies/'.$usd->id, ['version' => 1])->assertSessionHasErrors('record');
    $this->patch($this->base.'/currencies/'.$usd->id.'/change-rate', ['version' => 1, 'rate_to_default' => '2'])->assertSessionHasErrors('rate_to_default');
    $this->patch($this->base.'/currencies/'.$eur->id.'/set-default', ['rates' => [$eur->id => ['rate' => '1', 'version' => 1]]])->assertSessionHasErrors('rates');
    $this->patch($this->base.'/currencies/'.$eur->id.'/set-default', ['rates' => [
        $usd->id => ['rate' => '0.95', 'version' => 1], $eur->id => ['rate' => '1', 'version' => 1],
    ]])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    expect(Currency::where('default_slot', 1)->count())->toBe(1)
        ->and($eur->fresh()->is_default)->toBeTrue()->and($usd->fresh()->is_default)->toBeFalse()
        ->and($usd->fresh()->rate_to_default)->toBe('0.95000000');
});

it('rejects zero negative exponent and overprecision rates', function (string $rate) {
    $this->post($this->base.'/currencies', ['name' => 'Invalid', 'code' => 'BAD', 'rate_to_default' => $rate])->assertSessionHasErrors('rate_to_default');
})->with(['0', '-1', '1e3', '0.123456789', '1000000000000']);

it('enforces read-only grants in routes views and direct actions', function (bool $direct) {
    $this->user->roles()->detach();
    if ($direct) {
        $this->user->permissions()->attach(Permission::where('name', 'units.view')->firstOrFail());
    } else {
        $role = Role::create(['name' => 'reference-reader']);
        $role->permissions()->attach(Permission::where('name', 'units.view')->firstOrFail());
        $this->user->roles()->attach($role);
    }
    $this->user->unsetRelations();
    $this->get($this->base.'/units')->assertOk()->assertDontSee('href="'.$this->base.'/units/create"', false);
    $this->get($this->base.'/units/create')->assertForbidden();
    $this->get($this->base.'/partners')->assertForbidden();
    $this->post($this->base.'/units', ['name' => 'Forbidden', 'code' => 'NO'])->assertForbidden();
    ($this->openReferenceContext)();
    expect(fn () => app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::UNITS, ['name' => 'Forbidden', 'code' => 'NO']))
        ->toThrow(AuthorizationException::class);
})->with([true, false]);

it('requires explicit database access even for administrators', function () {
    $this->user->databases()->delete();
    $this->get($this->base.'/units')->assertForbidden();
});

it('keeps partner aggregates complete in database copies', function () {
    $tables = app(OperationalCopyCatalog::class)->resolve('include', ['partners']);
    expect($tables)->toContain('partners', 'partner_details', 'partner_partner_type', 'partner_types');
    expect(array_search('partners', $tables, true))->toBeLessThan(array_search('partner_details', $tables, true));
});

it('does not resolve record identifiers from another operational database', function () {
    ($this->openReferenceContext)();
    $foreignDatabase = create_operational_database($this->tenant, ['is_default' => false]);
    $foreign = Unit::create(['name' => 'Other database', 'code' => 'OTHER']);
    $this->get($this->base.'/units/'.$foreign->id)->assertNotFound();
    $this->put($this->base.'/units/'.$foreign->id, ['name' => 'Changed', 'code' => 'OTHER', 'version' => 1])->assertNotFound();
});

it('reserves archived codes and rejects stale archival', function () {
    ($this->openReferenceContext)();
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $this->delete($this->base.'/units/'.$unit->id, ['version' => 2])->assertStatus(409);
    $this->delete($this->base.'/units/'.$unit->id, ['version' => 1])->assertRedirect();
    $this->post($this->base.'/units', ['name' => 'Another piece', 'code' => 'PC'])->assertSessionHasErrors('code');
});

it('creates batches atomically and preserves the batch form', function (string $resource) {
    $this->get($this->base.'/'.$resource.'/create-batch?count=2')->assertOk();
    $rows = [['name' => 'First', 'code' => 'FIRST'], ['name' => 'Second', 'code' => 'SECOND']];
    $this->post($this->base.'/'.$resource.'/create-batch', ['rows' => $rows])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $class = ReferenceResource::from($resource)->model();
    expect($class::count())->toBe(2);
    $duplicates = [['name' => 'Third', 'code' => 'THIRD'], ['name' => 'First', 'code' => 'FIRST']];
    $this->post($this->base.'/'.$resource.'/create-batch', ['rows' => $duplicates])->assertSessionHasErrors();
    ($this->openReferenceContext)();
    expect($class::count())->toBe(2);
})->with(['units', 'account-types', 'partner-types', 'expenses']);

it('rolls back a partially written direct batch when a later row fails validation', function () {
    ($this->openReferenceContext)();
    expect(fn () => app(App\Services\ReferenceData\ReferenceDataService::class)->createBatch($this->user, ReferenceResource::UNITS,
        [['name' => 'First', 'code' => 'DUP'], ['name' => 'Second', 'code' => 'DUP']]))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect(Unit::count())->toBe(0);
});

it('preserves exact eight decimal rates on SQLite', function () {
    ($this->openReferenceContext)();
    Currency::create(['name' => 'Base', 'code' => 'BASE', 'rate_to_default' => '1']);
    $this->post($this->base.'/currencies', ['name' => 'Precise', 'code' => 'EXACT', 'rate_to_default' => '999999999999.12345678'])
        ->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    expect(Currency::where('code', 'EXACT')->sole()->rate_to_default)->toBe('999999999999.12345678');
});

it('denies expired subscription writes while keeping reference lists readable', function () {
    $subscription = $this->tenant->subscriptions()->firstOrFail();
    $subscription->update(['starts_at' => now()->subMonths(2), 'ends_at' => now()->subMonth(), 'grace_ends_at' => null]);
    app(App\Services\Plans\PlanResolver::class)->forget($this->tenant);
    $this->get($this->base.'/units')->assertOk();
    $this->post($this->base.'/units', ['name' => 'Expired', 'code' => 'NO'])->assertForbidden();
});

it('rolls back the partner aggregate if its detail write fails', function () {
    ($this->openReferenceContext)();
    $type = PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    Illuminate\Support\Facades\DB::connection('operational')->unprepared("CREATE TRIGGER fail_partner_details BEFORE INSERT ON partner_details BEGIN SELECT RAISE(ABORT, 'Injected detail failure'); END");
    expect(fn () => app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::PARTNERS, [
        'name' => 'Rollback', 'code' => 'ROLLBACK', 'is_active' => true, 'type_ids' => [$type->id], 'details' => ['phone' => '123'],
    ]))->toThrow(Illuminate\Database\QueryException::class);
    expect(Partner::count())->toBe(0)
        ->and(Illuminate\Support\Facades\DB::connection('operational')->table('partner_partner_type')->count())->toBe(0);
});

it('keeps partner list query counts bounded as the list grows', function () {
    ($this->openReferenceContext)();
    $type = PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    for ($index = 0; $index < 12; $index++) {
        app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::PARTNERS, [
            'name' => 'Partner '.$index, 'code' => 'P'.$index, 'is_active' => true, 'type_ids' => [$type->id], 'details' => ['phone' => '123'],
        ]);
    }
    $reads = [];
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$reads): void {
        if ($query->connectionName === 'operational' && str_starts_with(mb_strtolower($query->sql), 'select')) {
            $reads[] = $query->sql;
        }
    });
    $this->get($this->base.'/partners?per_page=15')->assertOk();
    // Count + page + eager-loaded types + details + type filter options;
    // allow a small fixed margin for context/storage inspection.
    expect(count($reads))->toBeLessThanOrEqual(8);
});

it('copies partners with their details and types into an isolated destination', function () {
    ($this->openReferenceContext)();
    $type = PartnerType::create(['name' => 'Vendor', 'code' => 'VENDOR']);
    $partner = app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::PARTNERS, [
        'name' => 'Copied partner', 'code' => 'COPY', 'is_active' => true, 'type_ids' => [$type->id], 'details' => ['phone' => '00123'],
    ]);
    $this->post($this->base.'/databases', ['name' => 'Reference copy', 'driver' => 'sqlite', 'copy_mode' => 'include',
        'copy_source' => $this->database->id, 'copy_tables' => ['partners']])->assertRedirect()->assertSessionHasNoErrors();
    $target = $this->tenant->operationalDatabases()->where('name', 'Reference copy')->firstOrFail();
    app(TenantConnectionManager::class)->initialize($target);
    $copied = Partner::with(['types', 'details'])->findOrFail($partner->id);
    expect($copied->details->phone)->toBe('00123')->and($copied->types->modelKeys())->toBe([$type->id]);
});

it('supports partner batch forms and nullable contacts', function () {
    ($this->openReferenceContext)();
    $type = PartnerType::create(['name' => 'Customer', 'code' => 'CUSTOMER']);
    $this->get($this->base.'/partners/create-batch?count=2')->assertOk();
    $rows = array_map(fn ($index) => ['name' => 'Partner '.$index, 'code' => 'PARTNER'.$index,
        'is_active' => true, 'type_ids' => [$type->id], 'details' => ['email' => null, 'phone' => null]], [1, 2]);
    $this->post($this->base.'/partners/create-batch', ['rows' => $rows])->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    expect(Partner::count())->toBe(2)->and(App\Models\Operational\PartnerDetail::count())->toBe(2);
    $rows[0]['type_ids'] = [$type->id, $type->id];
    $this->post($this->base.'/partners/create-batch', ['rows' => $rows])->assertSessionHasErrors('rows.0.type_ids.0');
});

it('separates currency metadata rate and default permissions', function () {
    ($this->openReferenceContext)();
    app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::CURRENCIES, ['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $eur = app(SaveReferenceRecord::class)->handle($this->user, ReferenceResource::CURRENCIES, ['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '1.05']);
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'currencies.update')->firstOrFail());
    $this->user->unsetRelations();
    $this->put($this->base.'/currencies/'.$eur->id, ['name' => 'Updated euro', 'code' => 'EUR', 'version' => 1, 'rate_to_default' => '99', 'default_slot' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->patch($this->base.'/currencies/'.$eur->id.'/change-rate', ['version' => 2, 'rate_to_default' => '99'])->assertForbidden();
    $this->patch($this->base.'/currencies/'.$eur->id.'/set-default', ['rates' => []])->assertForbidden();
    ($this->openReferenceContext)();
    expect($eur->fresh()->rate_to_default)->toBe('1.05000000')->and($eur->fresh()->is_default)->toBeFalse();
});

it('seeds starter partner types idempotently without restoring archived types', function () {
    ($this->openReferenceContext)();
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect(PartnerType::count())->toBe(2);
    $customer = PartnerType::where('code', 'CUSTOMER')->firstOrFail();
    $customer->update(['name' => 'Local customer label']);
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect($customer->fresh()->name)->toBe('Local customer label')
        ->and(PartnerType::where('code', 'CUSTOMER')->count())->toBe(1);
    PartnerType::where('code', 'VENDOR')->firstOrFail()->delete();
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect(PartnerType::count())->toBe(1)->and(PartnerType::withTrashed()->count())->toBe(2);
});

it('seeds basic units without replacing customized or archived units and material conversions', function () {
    ($this->openReferenceContext)();
    $piece = Unit::create(['code' => 'PC', 'name' => 'Local piece']);
    $box = Unit::create(['code' => 'BOX', 'name' => 'Box']);
    $box->delete();
    $kilogram = Unit::create(['code' => 'KILO', 'name' => 'Kilogram']);

    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);

    expect(Unit::withTrashed()->count())->toBe(8)
        ->and(Unit::count())->toBe(7)
        ->and($piece->fresh()->name)->toBe('Local piece')
        ->and($box->fresh()->trashed())->toBeTrue()
        ->and($kilogram->fresh()->code)->toBe('KILO')
        ->and(Unit::where('code', 'KG')->exists())->toBeFalse()
        ->and(Unit::where('code', 'ML')->sole()->name)->toBe('Millilitre')
        ->and(App\Models\Operational\MaterialUnit::count())->toBe(0);
});

it('seeds USD based starter currencies and preserves tenant rates and archives on subsequent runs', function () {
    ($this->openReferenceContext)();
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect(Currency::pluck('code')->all())->toEqualCanonicalizing(['USD', 'EUR', 'SYP', 'TRY'])
        ->and(Currency::where('default_slot', 1)->sole()->code)->toBe('USD')
        ->and(Currency::where('code', 'USD')->sole()->rate_to_default)->toBe('1.00000000')
        ->and(Currency::where('code', 'EUR')->sole()->rate_to_default)->toBe('1.09890000');
    $euro = Currency::where('code', 'EUR')->sole();
    $euro->update(['name' => 'Local euro', 'rate_to_default' => '1.23456789']);
    $lira = Currency::where('code', 'TRY')->sole();
    $lira->delete();
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect(Currency::withTrashed()->count())->toBe(4)
        ->and($euro->fresh()->name)->toBe('Local euro')
        ->and($euro->fresh()->rate_to_default)->toBe('1.23456789')
        ->and($lira->fresh()->trashed())->toBeTrue();
});

it('leaves an existing non USD currency setup untouched by starter seeding', function () {
    ($this->openReferenceContext)();
    $base = new Currency(['name' => 'Tenant base', 'code' => 'EUR', 'rate_to_default' => '1']);
    $base->default_slot = 1;
    $base->save();
    $this->seed(Database\Seeders\Operational\ReferenceDataSeeder::class);
    expect(Currency::count())->toBe(1)
        ->and($base->fresh()->is_default)->toBeTrue()
        ->and($base->fresh()->rate_to_default)->toBe('1.00000000');
});

it('rejects unsafe list options before constructing reference queries', function () {
    $this->getJson($this->base.'/units?sort=rate_to_default&per_page=100000')->assertUnprocessable()
        ->assertJsonValidationErrors(['sort', 'per_page']);
    $this->getJson($this->base.'/partners?type=foreign-id')->assertUnprocessable()->assertJsonValidationErrors('type');
});

it('configures material-specific defaults and displays exact unit conversions', function () {
    ($this->openReferenceContext)();
    $piece = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $box = Unit::create(['name' => 'Box', 'code' => 'BOX']);
    $material = App\Models\Operational\Material::create(['name' => 'Screws']);
    $other = App\Models\Operational\Material::create(['name' => 'Bolts']);
    $payload = ['version' => $material->version, 'default_unit_id' => $piece->id,
        'conversions' => [['unit_id' => $box->id, 'rate_to_default' => '12.125']]];
    $this->get($this->base.'/materials/'.$material->id.'/units')->assertOk();
    $this->post($this->base.'/materials/'.$material->id.'/units', $payload)->assertRedirect()->assertSessionHasNoErrors();
    ($this->openReferenceContext)();
    $payload['version'] = $other->version;
    $payload['conversions'][0]['rate_to_default'] = '24';
    $this->post($this->base.'/materials/'.$other->id.'/units', $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->base.'/units')->assertOk()->assertDontSee('Default unit by material')->assertDontSee('Screws')->assertDontSee('Bolts');
    $this->get($this->base.'/units/'.$box->id.'?section=materials')->assertOk()->assertSee('Default unit by material')->assertSee('Screws')->assertSee('Bolts')->assertSee('12.125')->assertSee('24.000');
    $this->get($this->base.'/units/'.$piece->id.'?section=materials')->assertOk()->assertSee('Screws')->assertSee('Bolts')->assertDontSee('12.125');
    ($this->openReferenceContext)();
    $service = app(App\Services\ReferenceData\ReferenceDataService::class);
    expect($service->normalizeQuantity($this->user, $material->id, $box->id, '0.1'))->toBe('1.2125')
        ->and($service->normalizeQuantity($this->user, $other->id, $box->id, '0.1'))->toBe('2.4')
        ->and($service->normalizeQuantity($this->user, $material->id, $piece->id, '0'))->toBe('0');
    $this->get($this->base.'/materials/'.$material->id.'/units')->assertOk()->assertSee('12.125');
    $this->delete($this->base.'/units/'.$piece->id, ['version' => $piece->version])->assertSessionHasErrors('record');
    $this->delete($this->base.'/units/'.$box->id, ['version' => $box->version])->assertSessionHasErrors('record');
    expect(app(OperationalCopyCatalog::class)->resolve('include', ['materials']))->toContain('materials', 'units', 'material_units');
});

it('preserves existing material conversion factors and rejects stale configuration', function () {
    ($this->openReferenceContext)();
    $piece = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $box = Unit::create(['name' => 'Box', 'code' => 'BOX']);
    $material = App\Models\Operational\Material::create(['name' => 'Protected']);
    $url = $this->base.'/materials/'.$material->id.'/units';
    $payload = ['version' => $material->version, 'default_unit_id' => $piece->id,
        'conversions' => [['unit_id' => $box->id, 'rate_to_default' => '12']]];
    $this->post($url, $payload)->assertSessionHasNoErrors();
    $this->post($url, $payload)->assertStatus(409);
    ($this->openReferenceContext)();
    $payload['version'] = $material->fresh()->version;
    $payload['conversions'][0]['rate_to_default'] = '13';
    $this->post($url, $payload)->assertSessionHasErrors('default_unit_id');
    $payload['conversions'] = [];
    $this->post($url, $payload)->assertSessionHasErrors('default_unit_id');
    ($this->openReferenceContext)();
    expect(App\Models\Operational\MaterialUnit::where('unit_id', $box->id)->sole()->rate_to_default)->toBe('12.00000000');
});

it('requires both material and unit permissions for configuring conversions', function () {
    ($this->openReferenceContext)();
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $material = App\Models\Operational\Material::create(['name' => 'Restricted']);
    $this->user->roles()->detach();
    $this->user->permissions()->attach(Permission::where('name', 'units.update')->sole());
    $this->post($this->base.'/materials/'.$material->id.'/units', ['version' => $material->version,
        'default_unit_id' => $unit->id, 'conversions' => []])->assertForbidden();
    $this->get($this->base.'/units')->assertOk()->assertDontSee('Restricted')->assertDontSee('Default unit by material');
    $this->get($this->base.'/units/'.$unit->id.'?section=materials')->assertOk()->assertDontSee('Restricted')->assertDontSee('Default unit by material');
    ($this->openReferenceContext)();
    expect(fn () => app(App\Services\ReferenceData\ReferenceDataService::class)->unitMaterials($this->user, $unit->id))->toThrow(AuthorizationException::class);
    expect(App\Models\Operational\MaterialUnit::count())->toBe(0);
});

it('rejects duplicate and unavailable conversion units without partial saves', function () {
    ($this->openReferenceContext)();
    $unit = Unit::create(['name' => 'Piece', 'code' => 'PC']);
    $material = App\Models\Operational\Material::create(['name' => 'Validated']);
    $this->post($this->base.'/materials/'.$material->id.'/units', ['version' => $material->version,
        'default_unit_id' => $unit->id, 'conversions' => [['unit_id' => $unit->id, 'rate_to_default' => '2']]])
        ->assertSessionHasErrors('conversions.0.unit_id');
    $this->post($this->base.'/materials/'.$material->id.'/units', ['version' => $material->version,
        'default_unit_id' => (string) Str::ulid(), 'conversions' => []])->assertSessionHasErrors('default_unit_id');
    ($this->openReferenceContext)();
    expect(App\Models\Operational\MaterialUnit::count())->toBe(0);
});
