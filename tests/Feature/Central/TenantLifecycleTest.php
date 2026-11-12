<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Central tenant lifecycle (Spec §5, §13, §35)
|--------------------------------------------------------------------------
|
| The property worth protecting is the boundary between the two switches that
| now sit next to each other: `TenantStatus` answers "does this tenant work",
| `SubscriptionStatus` answers "what may it do". Suspending must therefore close
| the door *without* ending a paid term — and a tenant the delete pipeline owns
| must not be recoverable by posting to the operator endpoint.
|
*/

use App\Enums\PlanLimit;
use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();

    $this->plan = Plan::factory()->create([
        'name' => 'Enterprise',
        'slug' => 'enterprise',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3],
    ]);

    $this->tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan]);
    $this->tenantUrl = $this->baseUrl.'/tenants/'.$this->tenant->id;
});

it('suspends a tenant without touching its subscription', function () {
    $subscription = $this->tenant->currentSubscription();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend')
        ->assertRedirect($this->tenantUrl)
        ->assertSessionHas('status');

    $tenant = $this->tenant->fresh();
    $current = $tenant->currentSubscription();

    expect($tenant->status->value)->toBe('suspended')
        ->and($tenant->canAuthenticate())->toBeFalse()
        // Billing is a different switch: the same row, still active, still
        // granting exactly what it granted an hour ago.
        ->and($current?->id)->toBe($subscription->id)
        ->and($current?->status->value)->toBe('active')
        ->and(app(App\Services\Plans\PlanResolver::class)->resolve($tenant)->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(3);
});

it('refuses to enter a suspended tenant', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend');

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/handoff')
        ->assertRedirect($this->tenantUrl)
        ->assertSessionHas('error');
});

it('brings a suspended tenant back', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend');

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/activate')
        ->assertRedirect($this->tenantUrl);

    expect($this->tenant->fresh()->status->value)->toBe('active')
        ->and($this->tenant->fresh()->canAuthenticate())->toBeTrue();
});

it('recovers a tenant the provisioner abandoned as failed', function () {
    $this->tenant->update(['status' => TenantStatus::FAILED]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/activate')
        ->assertRedirect($this->tenantUrl);

    expect($this->tenant->fresh()->status->value)->toBe('active');
});

it('never revives a tenant the delete pipeline owns', function () {
    $this->tenant->update(['status' => TenantStatus::DELETED]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/activate')
        ->assertRedirect($this->tenantUrl)
        ->assertSessionHas('error');

    expect($this->tenant->fresh()->status->value)->toBe('deleted');
});

it('is idempotent, because a double click is not a mistake', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend');

    // Already suspended: the action treats "where it already is" as done
    // rather than as a failed transition.
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend')
        ->assertRedirect($this->tenantUrl)
        ->assertSessionHas('status');

    expect($this->tenant->fresh()->status->value)->toBe('suspended');
});

it('offers only the move the lifecycle allows', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->tenantUrl)
        ->assertOk()
        ->assertSee('Suspend')
        ->assertDontSee('Activate');

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$this->tenant->id.'/suspend');

    $this->actingAs($this->admin, 'central')
        ->get($this->tenantUrl)
        ->assertOk()
        ->assertSee('Activate')
        ->assertDontSee('Suspend');
});

it('provisions a tenant already bound to a dated plan term', function () {
    $starts = now()->addMonth()->toDateString();
    $ends = now()->addMonths(13)->toDateString();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants', [
            'name' => 'Globex GmbH',
            'domain' => 'globex.localhost',
            'admin_email' => 'admin@globex.localhost',
            'admin_password' => 'password123',
            'plan' => $this->plan->id,
            'plan_starts_at' => $starts,
            'plan_ends_at' => $ends,
        ]);

    $tenant = Tenant::query()->where('name', 'Globex GmbH')->firstOrFail();
    $subscription = $tenant->currentSubscription();

    // The term came into existence with the tenant, rather than needing a
    // follow-up edit that nobody remembers to make.
    expect($subscription)->not->toBeNull()
        ->and($subscription->starts_at->toDateString())->toBe($starts)
        ->and($subscription->ends_at->toDateString())->toBe($ends)
        ->and($subscription->plan_id)->toBe($this->plan->id);
});

it('refuses a term that ends before it starts', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants', [
            'name' => 'Backwards GmbH',
            'domain' => 'backwards.localhost',
            'admin_email' => 'admin@backwards.localhost',
            'admin_password' => 'password123',
            'plan' => $this->plan->id,
            'plan_starts_at' => now()->toDateString(),
            'plan_ends_at' => now()->subYear()->toDateString(),
        ])
        ->assertSessionHasErrors('plan_ends_at');

    expect(Tenant::query()->where('name', 'Backwards GmbH')->exists())->toBeFalse();
});

it('refuses to start a new tenant on a retired plan, and says why', function () {
    $this->plan->update(['is_active' => false]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants', [
            'name' => 'Retired Ltd',
            'domain' => 'retired.localhost',
            'admin_email' => 'admin@retired.localhost',
            'admin_password' => 'password123',
            'plan' => $this->plan->id,
        ])
        ->assertSessionHasErrors('provisioning')
        ->assertSessionHasErrors([
            'provisioning' => 'Plan [Enterprise] is retired and cannot be assigned to a new tenant.',
        ]);

    // Refused before any row was written, so there is no half-built tenant.
    expect(Tenant::query()->where('name', 'Retired Ltd')->exists())->toBeFalse();
});
