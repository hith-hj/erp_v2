<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Central plan catalogue (Spec §5, §28)
|--------------------------------------------------------------------------
|
| The invariants worth pinning here are the ones a screen cannot enforce on its
| own: a blank limit must stay *absent* rather than becoming zero, a stale edit
| must be refused rather than silently win, a retired template must keep
| working for the tenants already bound to it, and a fork must not become a
| child of the template it copied.
|
*/

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);

    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
});

it('keeps the catalogue closed to guests', function () {
    $this->get($this->baseUrl.'/plans')->assertRedirect();
});

it('lists every template with what it declares', function () {
    Plan::factory()->create([
        'name' => 'Enterprise',
        'slug' => 'enterprise',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5],
    ]);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/plans')
        ->assertOk()
        ->assertSee('Enterprise')
        ->assertSee('enterprise')
        ->assertSee('Operational databases')
        ->assertSee('5')
        ->assertDontSee('max_operational_databases = 5');
});

it('creates a template from the form', function () {
    $response = $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans', [
            'name' => 'Enterprise EU',
            'slug' => 'enterprise-eu',
            'description' => 'Regional variant.',
            'limits' => [
                PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7,
                PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 2000,
            ],
            'is_active' => '1',
        ]);

    $plan = Plan::query()->where('slug', 'enterprise-eu')->firstOrFail();

    $response->assertRedirect($this->baseUrl.'/plans/'.$plan->id);

    expect($plan->name)->toBe('Enterprise EU')
        // Ints, not floats: the blob is JSON, and `json_encode(7.0)` is `7`.
        ->and($plan->limits())->toBe([
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 7,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 2000,
        ])
        ->and($plan->is_active)->toBeTrue();
});

it('leaves a blank limit out entirely, because blank means inherit', function () {
    $this->actingAs($this->admin, 'central')->post($this->baseUrl.'/plans', [
        'name' => 'Sparse',
        'slug' => 'sparse',
        // Only one key is filled in; the others never reach the server.
        'limits' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3],
    ]);

    $plan = Plan::query()->where('slug', 'sparse')->firstOrFail();

    // Storing `null` here would read as "this template says zero".
    expect(array_keys($plan->limits()))->toBe([PlanLimit::MAX_OPERATIONAL_DATABASES->value])
        ->and($plan->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB))->toBeNull();
});

it('grants and denies features from the tri-state control', function () {

    $this->actingAs($this->admin, 'central')->post($this->baseUrl.'/plans', [
        'name' => 'Mixed',
        'slug' => 'mixed',
        'features' => [
            'reporting.export' => '1',   // Grant
            'api.access' => '0',         // Deny — overrides the parent
            // Untouched keys stay out of the blob entirely.
        ],
    ]);

    $plan = Plan::query()->where('slug', 'mixed')->firstOrFail();

    // Loose comparison: a JSON object has no meaningful key order, and the
    // catalogue is read in whatever order the database returns.
    expect($plan->features())->toEqual([
        'reporting.export' => ['enabled' => true],
        'api.access' => ['enabled' => false],
    ]);
});

it('refuses an unknown feature key rather than dropping it', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans', [
            'name' => 'Crafted',
            'slug' => 'crafted',
            'features' => ['not.in.catalogue' => '1'],
        ])
        ->assertSessionHasErrors('features');

    expect(Plan::query()->where('slug', 'crafted')->exists())->toBeFalse();
});

it('refuses a crafted limit key instead of writing it into the blob', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans', [
            'name' => 'Crafted',
            'slug' => 'crafted',
            'limits' => ['max_warp_drives' => 9],
        ])
        ->assertSessionHasErrors('limits');

    expect(Plan::query()->where('slug', 'crafted')->exists())->toBeFalse();
});

it('refuses a duplicate slug', function () {
    Plan::factory()->create(['slug' => 'enterprise']);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans', ['name' => 'Another', 'slug' => 'enterprise'])
        ->assertSessionHasErrors('slug');

    expect(Plan::query()->where('slug', 'enterprise')->count())->toBe(1);
});

it('updates a template and bumps its version', function () {
    $plan = Plan::factory()->create(['name' => 'Before', 'slug' => 'before']);

    $this->actingAs($this->admin, 'central')
        ->put($this->baseUrl.'/plans/'.$plan->id, [
            'name' => 'After',
            'version' => $plan->version,
            'limits' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 9],
        ])
        ->assertRedirect($this->baseUrl.'/plans/'.$plan->id);

    $fresh = $plan->fresh();

    expect($fresh->name)->toBe('After')
        ->and($fresh->version)->toBe($plan->version + 1)
        ->and($fresh->limit(PlanLimit::MAX_OPERATIONAL_DATABASES))->toBe(9);
});

it('refuses an edit built on a stale version instead of overwriting', function () {
    $plan = Plan::factory()->create(['name' => 'Original']);

    // Another admin saves first: the version the first form was rendered with
    // is now history.
    $plan->update(['name' => 'Someone else']);

    $this->actingAs($this->admin, 'central')
        ->from($this->baseUrl.'/plans/'.$plan->id)
        ->put($this->baseUrl.'/plans/'.$plan->id, [
            'name' => 'Clobbered',
            'version' => $plan->version - 1,
        ])
        ->assertRedirect($this->baseUrl.'/plans/'.$plan->id)
        ->assertSessionHas('error');

    expect($plan->fresh()->name)->toBe('Someone else');
});

it('never lets a slug change, because it is the stable handle', function () {
    $plan = Plan::factory()->create(['name' => 'Handle', 'slug' => 'handle']);

    $this->actingAs($this->admin, 'central')
        ->put($this->baseUrl.'/plans/'.$plan->id, [
            'name' => 'Handle',
            'slug' => 'renamed',
            'version' => $plan->version,
        ]);

    expect($plan->fresh()->slug)->toBe('handle');
});

it('forks a template into an independent sibling', function () {

    $parent = Plan::factory()->create([
        'name' => 'Enterprise',
        'slug' => 'enterprise',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 10],
    ]);

    $source = Plan::factory()->inheriting($parent)->create([
        'name' => 'Enterprise EU',
        'slug' => 'enterprise-eu',
        'limits_json' => [PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2],
        'features_json' => ['reporting.export' => ['enabled' => true]],
        'is_system_default' => true,
    ]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans/'.$source->id.'/fork', [
            'fork_name' => 'Enterprise Acme',
            'fork_slug' => 'enterprise-acme',
        ]);

    $fork = Plan::query()->where('slug', 'enterprise-acme')->firstOrFail();

    expect($fork->limits())->toBe($source->limits())
        ->and($fork->features())->toBe($source->features())
        // A sibling, not a child: editing the source must not reprice the fork.
        ->and($fork->parent_id)->toBe($parent->id)
        // Cloning the system-default flag would make the bootstrap fallback
        // ambiguous.
        ->and($fork->is_system_default)->toBeFalse();
});

it('refuses to inherit from one of a template own descendants', function () {
    $root = Plan::factory()->create();
    $middle = Plan::factory()->inheriting($root)->create();
    $leaf = Plan::factory()->inheriting($middle)->create();

    $this->actingAs($this->admin, 'central')
        ->put($this->baseUrl.'/plans/'.$middle->id, [
            'name' => $middle->name,
            'parent_id' => $leaf->id,
            'version' => $middle->version,
        ])
        ->assertSessionHasErrors('parent_id');

    expect($middle->fresh()->parent_id)->toBe($root->id);
});

it('retires a template without breaking the tenants already on it', function () {
    $plan = Plan::factory()->create(['slug' => 'enterprise', 'is_active' => true]);
    $tenant = Tenant::factory()->subscribed($plan)->create();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans/'.$plan->id.'/retire')
        ->assertRedirect($this->baseUrl.'/plans');

    // Gone from the picker...
    expect(Plan::query()->assignable()->whereKey($plan->id)->exists())->toBeFalse()
        // ...but the binding, and the row itself, are untouched.
        ->and($plan->fresh()->exists())->toBeTrue()
        ->and($tenant->fresh()->currentPlan()?->id)->toBe($plan->id);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/plans/'.$plan->id.'/restore')
        ->assertRedirect($this->baseUrl.'/plans');

    expect(Plan::query()->assignable()->whereKey($plan->id)->exists())->toBeTrue();
});
