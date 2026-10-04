<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 14 — Central-to-tenant handoff (Step 14.1 / Spec §17, §32)
|--------------------------------------------------------------------------
*/

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\TenantHandoff;
use App\Models\Primary\Role;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Tenancy\TenantContext;
use App\Services\Tenancy\TenantHandoff as HandoffService;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
    $this->plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);
});

/**
 * Build an active tenant with a migrated primary database and an `admin`
 * role holder, so a handoff has somebody to sign in as.
 *
 * @return array{0: App\Models\Central\Tenant, 1: PrimaryUser}
 */
function handoff_tenant(string $host = 'acme.localhost', string $email = 'admin@acme.test'): array
{
    $tenant = create_tenant_with_domain($host, ['plan' => plan_id_for_handoff()]);
    create_tenant_primary_database($tenant);

    $user = create_tenant_user($email);
    $user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));

    return [$tenant, $user];
}

function plan_id_for_handoff(): ?string
{
    return Plan::query()->first()?->id;
}

/**
 * Pull the plain token back out of an absolute handoff URL.
 */
function handoff_token_from(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return (string) ($query['token'] ?? '');
}

it('issues a handoff that signs the central admin into the tenant', function () {
    [$tenant, $tenantAdmin] = handoff_tenant();

    $response = $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff');

    $location = (string) $response->headers->get('Location');
    $response->assertRedirect();

    // The browser is sent to the *tenant's own host*, never to a tenant URL on
    // the central host (Spec §17 preferred flow).
    expect($location)->toStartWith('http://acme.localhost/handoff?token=');

    // Redeeming it on the tenant host lands on the tenant dashboard.
    $this->get($location)->assertRedirect('http://acme.localhost/dashboard');

    // A subsequent tenant screen proves the session really is the tenant admin.
    $this->get('http://acme.localhost/profile')
        ->assertOk()
        ->assertSee($tenantAdmin->email);
});

it('stores only a hash of the handoff token', function () {
    [$tenant] = handoff_tenant();

    $location = (string) $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff')
        ->headers->get('Location');

    $plain = handoff_token_from($location);
    $handoff = TenantHandoff::query()->sole();

    expect(mb_strlen($plain))->toBe(64)
        ->and($handoff->token_hash)->toBe(hash('sha256', $plain))
        ->and($handoff->token_hash)->not->toBe($plain)
        ->and($handoff->tenant_id)->toBe($tenant->id)
        ->and($handoff->central_user_id)->toBe($this->admin->id)
        ->and($handoff->isConsumed())->toBeFalse()
        // The plaintext token appears nowhere in the registry.
        ->and(TenantHandoff::query()->where('token_hash', 'like', '%'.$plain.'%')->exists())->toBeFalse();
});

it('refuses to redeem the same handoff twice', function () {
    [$tenant, $tenantAdmin] = handoff_tenant();

    $location = (string) $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff')
        ->headers->get('Location');

    $this->get($location)->assertRedirect('http://acme.localhost/dashboard');

    // The redemption is recorded for the audit trail.
    $handoff = TenantHandoff::query()->sole();
    expect($handoff->consumed_at)->not->toBeNull()
        ->and($handoff->central_user_id)->toBe($this->admin->id);

    // A second visit with the same link is refused.
    $this->get($location)
        ->assertRedirect('http://acme.localhost/login')
        ->assertSessionHas('error');
});

it('refuses a handoff issued for another tenant', function () {
    [$acme] = handoff_tenant();
    [$globex, $globexAdmin] = handoff_tenant('globex.localhost', 'admin@globex.test');

    $issued = app(HandoffService::class)->issue($globex, $this->admin);

    // Redeeming Globex's token while on the ACME host must fail…
    $this->get('http://acme.localhost/handoff?token='.$issued['token'])
        ->assertRedirect('http://acme.localhost/login');

    $this->get('http://acme.localhost/profile')->assertRedirect();

    // …and the miss must not consume Globex's token.
    expect(TenantHandoff::query()
        ->where('token_hash', hash('sha256', $issued['token']))
        ->sole()
        ->isConsumed())->toBeFalse();

    // On the Globex host the very same token works.
    $this->get($issued['url'])->assertRedirect('http://globex.localhost/dashboard');

    $this->get('http://globex.localhost/profile')
        ->assertOk()
        ->assertSee($globexAdmin->email);
});

it('refuses an expired handoff', function () {
    [$tenant] = handoff_tenant();

    $issued = app(HandoffService::class)->issue($tenant, $this->admin);
    TenantHandoff::query()->sole()->update(['expires_at' => now()->subMinute()]);

    $this->get($issued['url'])
        ->assertRedirect('http://acme.localhost/login')
        ->assertSessionHas('error');

    $this->get('http://acme.localhost/dashboard')->assertRedirect();
});

it('rejects a handoff URL without a token', function () {
    [$tenant] = handoff_tenant();

    $this->get('http://acme.localhost/handoff')
        ->assertRedirect('http://acme.localhost/login')
        ->assertSessionHas('error');
});

it('rejects an unknown handoff token', function () {
    [$tenant] = handoff_tenant();

    $this->get('http://acme.localhost/handoff?token=deadbeef')
        ->assertRedirect('http://acme.localhost/login')
        ->assertSessionHas('error');
});

it('refuses to enter a tenant that is not active', function () {
    $tenant = create_tenant_with_domain('acme.localhost', [
        'status' => App\Enums\TenantStatus::SUSPENDED,
        'plan' => $this->plan->id,
    ]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff')
        ->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id);

    expect(TenantHandoff::query()->count())->toBe(0);
});

it('requires a central admin to start a handoff', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);

    $response = $this->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login')
        ->and(TenantHandoff::query()->count())->toBe(0);
});

it('never resolves a tenant during the central request', function () {
    [$tenant] = handoff_tenant();

    // Issuing a handoff only mints a token and redirects the browser: the
    // central request itself must not touch TenantContext (Spec §17).
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/handoff')
        ->assertRedirect();

    $uri = tenancy_probe_route(['web', 'central-host']);

    $this->get($this->baseUrl.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', null);

    expect(app(TenantContext::class)->tenant())->toBeNull();
});
