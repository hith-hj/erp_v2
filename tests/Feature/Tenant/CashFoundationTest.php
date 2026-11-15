<?php

declare(strict_types=1);

use App\Actions\Finance\PostCash;
use App\Actions\Finance\SaveAccount;
use App\Actions\Finance\SaveCashier;
use App\Models\Operational\Account;
use App\Models\Operational\AccountType;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\Currency;
use App\Models\Operational\Material;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('cash.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->user, $this->database);
    $this->actingAs($this->user, 'tenant');
    $this->openCashContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
    ($this->openCashContext)();
    $this->currency = Currency::create(['name' => 'Dollar', 'code' => 'USD', 'rate_to_default' => '1']);
    $this->source = Cashier::create(['name' => 'Main safe', 'currency_id' => $this->currency->id, 'is_active' => true]);
    $this->destination = Cashier::create(['name' => 'Branch safe', 'currency_id' => $this->currency->id, 'is_active' => true]);
    $this->material = Material::create(['name' => 'Steel']);
    $this->type = AccountType::create(['name' => 'Labor']);
    $this->posting = fn (array $overrides = []): array => array_replace([
        'kind' => 'deposit', 'cashier_id' => $this->source->id,
        'amount' => '10.12345678', 'reason' => 'Opening balance', 'request_key' => (string) Str::ulid(),
    ], $overrides);
    $this->base = 'http://cash.localhost';
});

it('renders the tenant finance screens and sidebar links', function () {
    foreach (['/accounts/create?material_id='.$this->material->id, '/cashiers', '/cashiers/create', '/cashiers/'.$this->source->id.'/edit', '/cashiers/'.$this->source->id, '/cash-postings/create', '/cash-postings/create?kind=transfer'] as $path) {
        $this->get($this->base.$path)->assertOk();
    }
    $this->get($this->base.'/cashiers')->assertDontSee('Material cost accounts')->assertSee('Open cashier')->assertSee('Main safe');
});

it('preselects default cashiers and currencies while honoring an explicit cashier', function () {
    $this->source->default_slot = 1;
    $this->source->save();
    $this->currency->default_slot = 1;
    $this->currency->save();
    $this->get($this->base.'/cash-postings/create')->assertOk()->assertSee('value="'.$this->source->id.'" selected', false);
    $this->get($this->base.'/cash-postings/create?cashier_id='.$this->destination->id)->assertOk()->assertSee('name="cashier_id" value="'.$this->destination->id.'"', false);
    $this->get($this->base.'/cashiers/create')->assertOk()->assertSee('value="'.$this->currency->id.'" selected', false);
});

it('posts exact cash amounts and safely retries the same request', function () {
    $payload = ($this->posting)();
    $this->post($this->base.'/cash-postings', $payload)->assertRedirect($this->base.'/cashiers/'.$this->source->id.'?section=history')->assertSessionHasNoErrors();
    $this->post($this->base.'/cash-postings', $payload)->assertSessionHasNoErrors();
    ($this->openCashContext)();
    expect($this->source->fresh()->balance)->toBe('10.12345678')->and(CashPosting::count())->toBe(1)
        ->and(CashPosting::sole()->currency_code)->toBe('USD');
    $this->post($this->base.'/cash-postings', array_replace($payload, ['amount' => '2']))->assertSessionHasErrors('request_key');
    $this->get($this->base.'/cashiers/'.$this->source->id)->assertOk()->assertSee('10.123')->assertDontSee('10.12345678');
});

it('preserves full currency codes and supports independent transfer searches', function () {
    $this->currency->update(['code' => 'CURRENCY_CODE_LONGER_THAN_TEN']);
    $this->get($this->base.'/cash-postings/create?kind=transfer&search=Main&destination_search=Branch')->assertOk()->assertSee('Main safe')->assertSee('Branch safe');
    ($this->openCashContext)();
    $posting = app(PostCash::class)->handle($this->user, ($this->posting)());
    expect($posting->currency_code)->toBe('CURRENCY_CODE_LONGER_THAN_TEN');
});

it('transfers and reverses both balances without changing original postings', function () {
    app(PostCash::class)->handle($this->user, ($this->posting)());
    $transfer = app(PostCash::class)->handle($this->user, ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->destination->id, 'amount' => '0.00000001']));
    expect($this->source->fresh()->balance)->toBe('10.12345677')->and($this->destination->fresh()->balance)->toBe('0.00000001');
    $payload = ['reason' => 'Wrong safe', 'request_key' => (string) Str::ulid()];
    $this->post($this->base.'/cash-postings/'.$transfer->id.'/reverse', $payload)->assertSessionHasNoErrors();
    $this->post($this->base.'/cash-postings/'.$transfer->id.'/reverse', $payload)->assertSessionHasNoErrors();
    ($this->openCashContext)();
    expect($this->source->fresh()->balance)->toBe('10.12345678')->and($this->destination->fresh()->balance)->toBe('0')
        ->and(CashPosting::count())->toBe(3)->and($transfer->fresh()->kind)->toBe('transfer');
    $this->post($this->base.'/cash-postings/'.$transfer->id.'/reverse', ['reason' => 'Again', 'request_key' => (string) Str::ulid()])->assertSessionHasErrors('record');
    ($this->openCashContext)();
    expect(fn () => $transfer->update(['reason' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $transfer->delete())->toThrow(LogicException::class);
});

it('blocks insufficient funds and reversal of already spent deposits', function () {
    $this->post($this->base.'/cash-postings', ($this->posting)(['kind' => 'withdrawal']))->assertSessionHasErrors('amount');
    ($this->openCashContext)();
    $deposit = app(PostCash::class)->handle($this->user, ($this->posting)());
    app(PostCash::class)->handle($this->user, ($this->posting)(['kind' => 'withdrawal']));
    $this->post($this->base.'/cash-postings/'.$deposit->id.'/reverse', ['reason' => 'Undo', 'request_key' => (string) Str::ulid()])->assertSessionHasErrors('amount');
    ($this->openCashContext)();
    expect($this->source->fresh()->balance)->toBe('0')->and(CashPosting::count())->toBe(2);
});

it('rejects invalid amounts without rounding', function (string $amount) {
    $this->post($this->base.'/cash-postings', ($this->posting)(['amount' => $amount]))->assertSessionHasErrors('amount');
    ($this->openCashContext)();
    expect(CashPosting::count())->toBe(0)->and($this->source->fresh()->balance)->toBe('0');
})->with(['0', '-1', '1e3', '0.000000001', '10000000000000000', '1,000']);

it('rejects mismatched currencies inactive cashiers and self transfers', function () {
    $other = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '1.1']);
    $this->destination->update(['currency_id' => $other->id]);
    $this->post($this->base.'/cash-postings', ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->destination->id]))->assertSessionHasErrors('destination_id');
    $this->post($this->base.'/cash-postings', ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->source->id]))->assertSessionHasErrors('destination_id');
    ($this->openCashContext)();
    $this->source->update(['is_active' => false]);
    $this->post($this->base.'/cash-postings', ($this->posting)())->assertSessionHasErrors('cashier_id');
});

it('rolls back both cashier balances if writing the posting fails', function () {
    app(PostCash::class)->handle($this->user, ($this->posting)());
    CashPosting::creating(fn () => throw new RuntimeException('Injected cash failure'));
    expect(fn () => app(PostCash::class)->handle($this->user, ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->destination->id, 'amount' => '1'])))
        ->toThrow(RuntimeException::class);
    expect($this->source->fresh()->balance)->toBe('10.12345678')->and($this->destination->fresh()->balance)->toBe('0')->and(CashPosting::count())->toBe(1);
});

it('enforces specific posting permissions for HTTP and direct action callers', function () {
    $role = Role::create(['name' => 'Cash reader']);
    $role->permissions()->attach(Permission::where('name', 'cash-postings.view')->sole());
    $this->user->roles()->sync([$role->id]);
    $this->get($this->base.'/cashiers/'.$this->source->id)->assertOk()->assertDontSee('Post cash movement');
    $this->post($this->base.'/cash-postings', ($this->posting)())->assertForbidden();
    ($this->openCashContext)();
    expect(fn () => app(PostCash::class)->handle($this->user, ($this->posting)()))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $role->permissions()->sync([Permission::where('name', 'cash-postings.deposit')->sole()->id]);
    $this->post($this->base.'/cash-postings', ($this->posting)())->assertSessionHasNoErrors();
    $this->post($this->base.'/cash-postings', ($this->posting)(['kind' => 'withdrawal']))->assertForbidden();
    $this->post($this->base.'/cash-postings', ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->destination->id]))->assertForbidden();
});

it('protects default cashiers and detects stale metadata writes', function () {
    $data = ['name' => 'Default safe', 'currency_id' => $this->currency->id, 'is_active' => true];
    $this->post($this->base.'/cashiers', $data)->assertSessionHasNoErrors();
    ($this->openCashContext)();
    $cashier = Cashier::where('name', 'Default safe')->sole();
    expect($cashier->is_default)->toBeTrue();
    $this->put($this->base.'/cashiers/'.$cashier->id, $data + ['version' => $cashier->version])->assertSessionHasNoErrors();
    $this->put($this->base.'/cashiers/'.$cashier->id, $data + ['version' => $cashier->version])->assertStatus(409);
    ($this->openCashContext)();
    $this->delete($this->base.'/cashiers/'.$cashier->id, ['version' => $cashier->fresh()->version])->assertSessionHasErrors('record');
    $this->patch($this->base.'/cashiers/'.$this->source->id.'/set-default', ['version' => $this->source->version])->assertSessionHasNoErrors();
    ($this->openCashContext)();
    expect($this->source->fresh()->is_default)->toBeTrue()->and($cashier->fresh()->is_default)->toBeFalse();
});

it('retains cash history and freezes a cashier currency', function () {
    app(PostCash::class)->handle($this->user, ($this->posting)());
    $other = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'rate_to_default' => '1']);
    $this->put($this->base.'/cashiers/'.$this->source->id, ['name' => 'Main safe', 'currency_id' => $other->id, 'is_active' => true, 'version' => $this->source->fresh()->version])->assertSessionHasErrors('currency_id');
    ($this->openCashContext)();
    $this->delete($this->base.'/cashiers/'.$this->source->id, ['version' => $this->source->fresh()->version])->assertSessionHasErrors('record');
    $this->delete($this->base.'/currencies/'.$this->currency->id, ['version' => $this->currency->version])->assertSessionHasErrors('record');
});

it('creates stable material cost classifications and prevents duplicate or orphan identities', function () {
    $payload = ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true];
    $this->post($this->base.'/accounts', $payload)->assertSessionHasNoErrors();
    $this->post($this->base.'/accounts', $payload)->assertSessionHasErrors('account_type_id');
    ($this->openCashContext)();
    $account = Account::sole();
    $this->get($this->base.'/accounts/'.$account->id.'/edit')->assertOk()->assertSee('Steel');
    $this->delete($this->base.'/materials/'.$this->material->id, ['version' => $this->material->version])->assertSessionHasErrors('record');
    $this->delete($this->base.'/account-types/'.$this->type->id, ['version' => $this->type->version])->assertSessionHasErrors('record');
    $this->put($this->base.'/accounts/'.$account->id, array_replace($payload, ['is_active' => false, 'version' => $account->version]))->assertSessionHasNoErrors();
    $this->put($this->base.'/accounts/'.$account->id, $payload + ['version' => $account->version])->assertStatus(409);
});

it('rejects identifiers from another database and revoked database access', function () {
    create_operational_database($this->tenant, ['is_default' => false]);
    $currency = Currency::create(['name' => 'Foreign', 'code' => 'FOR', 'rate_to_default' => '1']);
    $foreign = Cashier::create(['name' => 'Foreign safe', 'currency_id' => $currency->id, 'is_active' => true]);
    ($this->openCashContext)();
    $this->post($this->base.'/cash-postings', ($this->posting)(['cashier_id' => $foreign->id]))->assertSessionHasErrors('cashier_id');
    ($this->openCashContext)();
    App\Models\Primary\UserDatabaseAccess::where('user_id', $this->user->id)->delete();
    expect(fn () => app(PostCash::class)->handle($this->user, ($this->posting)()))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => app(SaveCashier::class)->handle($this->user, ['name' => 'Denied', 'currency_id' => $this->currency->id, 'is_active' => true]))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => app(SaveAccount::class)->handle($this->user, ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true]))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('copies cashiers with their complete immutable posting history', function () {
    $deposit = app(PostCash::class)->handle($this->user, ($this->posting)());
    app(PostCash::class)->handle($this->user, ['reason' => 'Undo opening', 'request_key' => (string) Str::ulid()], $deposit->id);
    $this->post($this->base.'/databases', ['name' => 'Cash snapshot', 'driver' => 'sqlite', 'copy_source' => $this->database->id,
        'copy_mode' => 'include', 'copy_tables' => ['cashiers']])->assertRedirect()->assertSessionHasNoErrors();
    $database = $this->tenant->operationalDatabases()->where('name', 'Cash snapshot')->sole();
    app(TenantConnectionManager::class)->initialize($database);
    expect(CashPosting::count())->toBe(2)->and(Cashier::findOrFail($this->source->id)->balance)->toBe('0')
        ->and(CashPosting::where('reverses_id', $deposit->id)->count())->toBe(1)->and(Currency::count())->toBe(1);
});

it('preserves account classifications when renamed and copies their prerequisites', function () {
    $account = app(SaveAccount::class)->handle($this->user, ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true]);
    $this->type->update(['name' => 'Assembly labor']);
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=costs')->assertOk()->assertSee('Assembly labor');
    $this->post($this->base.'/databases', ['name' => 'Account snapshot', 'driver' => 'sqlite', 'copy_source' => $this->database->id,
        'copy_mode' => 'include', 'copy_tables' => ['accounts']])->assertSessionHasNoErrors();
    $database = $this->tenant->operationalDatabases()->where('name', 'Account snapshot')->sole();
    app(TenantConnectionManager::class)->initialize($database);
    expect(Account::sole()->account_type_id)->toBe($this->type->id)->and(Account::sole()->id)->toBe($account->id)
        ->and(Material::count())->toBe(1)->and(AccountType::sole()->name)->toBe('Assembly labor');
});

it('keeps read access separate from cashier and account mutations', function () {
    $role = Role::create(['name' => 'Finance reader']);
    $role->permissions()->sync(Permission::whereIn('name', ['accounts.view', 'cashiers.view'])->pluck('id'));
    $this->user->roles()->sync([$role->id]);
    $this->get($this->base.'/materials/'.$this->material->id)->assertOk()->assertDontSee('Add cost account');
    $this->get($this->base.'/cashiers')->assertOk()->assertDontSee('New record');
    $this->post($this->base.'/accounts', ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true])->assertForbidden();
    $this->patch($this->base.'/cashiers/'.$this->source->id.'/set-default', ['version' => $this->source->version])->assertForbidden();
    ($this->openCashContext)();
    expect(fn () => app(SaveAccount::class)->handle($this->user, ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect(fn () => app(SaveCashier::class)->handle($this->user, ['name' => 'Denied', 'currency_id' => $this->currency->id, 'is_active' => true]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('ignores forged balance inputs and preserves zero-balance posting history', function () {
    $this->post($this->base.'/cashiers', ['name' => 'New safe', 'currency_id' => $this->currency->id, 'is_active' => true, 'balance' => '999'])->assertSessionHasNoErrors();
    ($this->openCashContext)();
    expect(Cashier::where('name', 'New safe')->sole()->balance)->toBe('0');
    $deposit = app(PostCash::class)->handle($this->user, ($this->posting)());
    app(PostCash::class)->handle($this->user, ['reason' => 'Undo opening', 'request_key' => (string) Str::ulid()], $deposit->id);
    $this->delete($this->base.'/cashiers/'.$this->source->id, ['version' => $this->source->fresh()->version])->assertSessionHasErrors('record');
    ($this->openCashContext)();
    expect(CashPosting::count())->toBe(2)->and($this->source->fresh()->balance)->toBe('0');
});

it('rejects overflowing balances and keeps posting query counts stable', function () {
    $this->source->balance = '999999999999999999999999';
    $this->source->save();
    $this->post($this->base.'/cash-postings', ($this->posting)(['amount' => '1']))->assertSessionHasErrors('amount');
    ($this->openCashContext)();
    $this->source->balance = '0';
    $this->source->save();
    app(PostCash::class)->handle($this->user, ($this->posting)());
    $connection = Illuminate\Support\Facades\DB::connection('operational');
    $connection->enableQueryLog();
    app(App\Services\Finance\CashService::class)->index($this->user, [])['postings']->items();
    $baseline = count($connection->getQueryLog());
    $connection->disableQueryLog();
    for ($row = 0; $row < 24; $row++) {
        app(PostCash::class)->handle($this->user, ($this->posting)());
    }
    $connection->flushQueryLog();
    $connection->enableQueryLog();
    $page = app(App\Services\Finance\CashService::class)->index($this->user, [])['postings'];
    foreach ($page as $posting) {
        $posting->cashier->name;
        $posting->destination?->name;
        $posting->reversal?->id;
    }
    expect($page->count())->toBe(25)->and(count($connection->getQueryLog()))->toBeLessThanOrEqual($baseline + 1);
    $connection->disableQueryLog();
});

it('scopes cashier history to the opened cashier including incoming transfers', function () {
    app(PostCash::class)->handle($this->user, ($this->posting)(['reason' => 'Source deposit only']));
    app(PostCash::class)->handle($this->user, ($this->posting)(['kind' => 'transfer', 'destination_id' => $this->destination->id, 'amount' => '1', 'reason' => 'Incoming safe transfer']));
    $this->get($this->base.'/cashiers/'.$this->destination->id.'?cashier_id='.$this->source->id)
        ->assertOk()->assertSee('Incoming safe transfer')->assertDontSee('Source deposit only');
    $this->get($this->base.'/cash-postings')->assertRedirect($this->base.'/cashiers');
});

it('keeps cashier balance and cash history permissions independent', function () {
    $role = Role::create(['name' => 'Workspace reader']);
    $role->permissions()->attach(Permission::where('name', 'cash-postings.view')->sole());
    $this->user->roles()->sync([$role->id]);
    $this->get($this->base.'/cashiers')->assertOk()->assertDontSee('Current balance');
    $this->get($this->base.'/cashiers/'.$this->source->id)->assertOk()->assertSee('Cash history')->assertDontSee('Available balance');
    ($this->openCashContext)();
    $role->permissions()->sync([Permission::where('name', 'cashiers.view')->sole()->id]);
    $this->get($this->base.'/cashiers/'.$this->source->id)->assertOk()->assertSee('Available balance')->assertDontSee('Search posting reasons');
});

it('manages cost accounts through their material and scopes the list to that material', function () {
    $other = Material::create(['name' => 'Other material']);
    $otherType = AccountType::create(['name' => 'Unrelated costs']);
    app(SaveAccount::class)->handle($this->user, ['material_id' => $other->id, 'account_type_id' => $otherType->id, 'is_active' => true]);
    $payload = ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true];
    $target = $this->base.'/materials/'.$this->material->id.'?tab=costs';
    $this->post($this->base.'/accounts', $payload)->assertRedirect($target)->assertSessionHasNoErrors();
    ($this->openCashContext)();
    $account = Account::where('material_id', $this->material->id)->sole();
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=costs&material_id='.$other->id)
        ->assertOk()->assertSee('Labor')->assertDontSee('Unrelated costs');
    $this->get($this->base.'/accounts')->assertRedirect($this->base.'/materials');
    $this->get($this->base.'/accounts/create')->assertRedirect($this->base.'/materials');
    $this->get($this->base.'/accounts/create?material_id='.$this->material->id)
        ->assertOk()->assertSee('name="material_id" value="'.$this->material->id.'"', false)->assertDontSee('Find materials');
    $this->put($this->base.'/accounts/'.$account->id, $payload + ['version' => $account->version])->assertRedirect($target);
    ($this->openCashContext)();
    $this->delete($this->base.'/accounts/'.$account->id, ['version' => $account->fresh()->version])->assertRedirect($target);
});

it('separates material details configuration and maintenance into linked tabs', function () {
    $url = $this->base.'/materials/'.$this->material->id;
    $this->get($url)->assertOk()->assertSee('Material details')
        ->assertDontSee('Save changes')->assertDontSee('No cost accounts for this material.')->assertDontSee('Archive material');
    $this->get($url.'?tab=costs')->assertOk()->assertSee('No cost accounts for this material.')->assertDontSee('Save changes');
    $this->get($url.'?tab=edit')->assertOk()->assertSee('Save changes')->assertSee('Find parent materials')->assertDontSee('Archive material');
    $this->get($url.'?parent_search=Steel')->assertOk()->assertSee('Save changes');
    $this->get($url.'?tab=maintenance')->assertOk()->assertSee('Archive material')->assertDontSee('Save changes');
    $this->get($url.'?tab=unknown')->assertOk()->assertSee('Material details')->assertDontSee('Save changes');
    $this->get($url.'/units')->assertOk()->assertSee('Record maintenance')->assertSee('Material cost accounts');
    $this->from($url.'?tab=edit')->put($url, ['name' => '', 'version' => 1, '_material_tab' => 'edit'])
        ->assertRedirect($url.'?tab=edit')->assertSessionHasErrors('name');
    $this->get($url.'?tab=edit')->assertOk()->assertSee('Save changes');
});

it('keeps material viewing and cost-account permissions independent', function () {
    app(SaveAccount::class)->handle($this->user, ['material_id' => $this->material->id, 'account_type_id' => $this->type->id, 'is_active' => true]);
    $role = Role::create(['name' => 'Material workspace reader']);
    $role->permissions()->attach(Permission::where('name', 'materials.view')->sole());
    $this->user->roles()->sync([$role->id]);
    $this->get($this->base.'/materials/'.$this->material->id)->assertOk()->assertDontSee('Material cost accounts');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=costs')->assertOk()->assertDontSee('Labor');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=edit')->assertOk()->assertDontSee('Save changes');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=maintenance')->assertOk()->assertDontSee('Archive material');
    ($this->openCashContext)();
    $role->permissions()->sync([Permission::where('name', 'accounts.view')->sole()->id]);
    $this->actingAs($this->user->fresh(), 'tenant');
    $this->get($this->base.'/materials')->assertOk()->assertSee('Steel');
    $this->get($this->base.'/materials/'.$this->material->id.'?tab=costs')->assertOk()->assertSee('Labor')
        ->assertDontSee('Add cost account')->assertDontSee('Edit material')->assertDontSee('Archive material');
    $this->get($this->base.'/accounts/create?material_id='.$this->material->id)->assertForbidden();
});
