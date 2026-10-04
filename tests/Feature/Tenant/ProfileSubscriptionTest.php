<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Profile — the subscription panel is admin-only
|--------------------------------------------------------------------------
|
| What a workspace is subscribed to is billing-shaped information, so it is
| shown to the role that may act on it and to nobody else. The gate is a *role*
| check rather than a permission, so a wildcard permission grant cannot widen
| it, and a reader is not even shown a panel that declines them — that wording
| would confirm the subscription exists.
|
*/

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Primary\Role;
use App\Models\Primary\User as PrimaryUser;
use Database\Seeders\Primary\RbacSeeder;

// `tests/Pest.php` already binds `Tests\TestCase` to the whole `Feature` folder,
// so declaring `uses(...)` here would be a second, conflicting binding.

/**
 * A tenant user holding exactly the named role (and nothing else).
 */
function profile_role_user(string $role): PrimaryUser
{
    $user = create_tenant_user($role.'@acme.test');
    $user->roles()->sync([Role::where('name', $role)->firstOrFail()->id]);

    return $user->fresh();
}

beforeEach(function () {
    $this->plan = Plan::factory()->create([
        'name' => 'Enterprise',
        'slug' => 'enterprise-acme',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5],
    ]);

    $this->acme = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan]);
    create_tenant_primary_database($this->acme);

    // RBAC is tenant-local: seed *after* the tenant's primary database exists,
    // or the roles land somewhere the `primary` connection is no longer reading.
    $this->seed(RbacSeeder::class);

    $this->admin = profile_role_user('admin');
    $this->user = profile_role_user('user');
});

it('shows an admin the plan this workspace is subscribed to', function () {
    $this->actingAs($this->admin, 'tenant')
        ->get('http://acme.localhost/profile')
        ->assertOk()
        ->assertSee('Subscription')
        ->assertSee('Enterprise')
        ->assertSee('enterprise-acme')
        // A NULL `ends_at` is perpetual, which is what the term row says.
        ->assertSee('Perpetual')
        ->assertSee('Included limits')
        ->assertSee('Operational databases');
});

it('hides the plan from a tenant user who is not an admin', function () {
    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/profile')
        ->assertOk()
        // The account panel is still there: only the billing panel is withheld.
        ->assertSee($this->user->email)
        ->assertSee('Roles')
        ->assertDontSee('Subscription')
        ->assertDontSee('Enterprise')
        ->assertDontSee('Perpetual');
});

it('tells an admin when the workspace has no plan assigned at all', function () {
    // Cancelled rows are outside `subscriptions()->current()`, so this is the
    // same state as a workspace nobody ever subscribed.
    $this->acme->subscriptions()->delete();

    $this->actingAs($this->admin, 'tenant')
        ->get('http://acme.localhost/profile')
        ->assertOk()
        ->assertSee('Subscription')
        ->assertSee('No plan is assigned to this workspace yet');
});

it('does not render a subscription panel for a reader whose tenant has no plan', function () {
    $this->acme->subscriptions()->delete();

    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/profile')
        ->assertOk()
        ->assertDontSee('Subscription')
        ->assertDontSee('No plan is assigned');
});
