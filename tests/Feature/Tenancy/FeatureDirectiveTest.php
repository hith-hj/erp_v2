<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| @feature Blade directive — features gate the UI
|--------------------------------------------------------------------------
|
| The directive reads the same {@see FeatureChecker} the route middleware does,
| so a button and the route behind it can never disagree about what the tenant
| is allowed to do.
|
*/

use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Plans\SubscriptionManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Blade;

/**
 * Render both branches of the directive so a test can assert which one won.
 *
 * Each directive sits on its own line, as it would in a real template: Blade
 * only recognises a directive separated from the preceding text. The negative
 * branch is `@else` — `@elsefeature('k')` is an *else-if* on another feature
 * key, exactly as Blade derives it from `Blade::if` (as with `@elsecan`).
 */
function render_feature_blade(): string
{
    return Blade::render(
        "@feature('reporting.export')\nGRANTED\n@else\nWITHHELD\n@endfeature"
    );
}

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);
});

it('renders the body when the tenant plan grants the feature', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $tenant = Tenant::factory()->create();
    app(SubscriptionManager::class)->assign($tenant, $plan);

    app(TenantContext::class)->setTenant($tenant->fresh());

    expect(render_feature_blade())->toContain('GRANTED')
        ->and(render_feature_blade())->not->toContain('WITHHELD');
});

it('renders the else branch when the plan does not grant the feature', function () {
    $plan = Plan::factory()->create(['features_json' => []]);

    $tenant = Tenant::factory()->create();
    app(SubscriptionManager::class)->assign($tenant, $plan);

    app(TenantContext::class)->setTenant($tenant->fresh());

    expect(render_feature_blade())->toContain('WITHHELD')
        ->and(render_feature_blade())->not->toContain('GRANTED');
});

it('renders the body for a feature granted only by a live extension', function () {
    $plan = Plan::factory()->create(['features_json' => []]);

    $tenant = Tenant::factory()->create();
    app(SubscriptionManager::class)->assign($tenant, $plan);
    app(SubscriptionManager::class)->extendFeature($tenant->fresh(), 'reporting.export');

    app(TenantContext::class)->setTenant($tenant->fresh());

    // A capability bought as an extension lights up the UI too.
    expect(render_feature_blade())->toContain('GRANTED');
});

it('renders the else branch outside a tenant context', function () {
    app(TenantContext::class)->clear();

    expect(render_feature_blade())->toContain('WITHHELD')
        ->and(render_feature_blade())->not->toContain('GRANTED');
});

it('treats elsefeature as an else-if on another feature key', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $tenant = Tenant::factory()->create();
    app(SubscriptionManager::class)->assign($tenant, $plan);

    app(TenantContext::class)->setTenant($tenant->fresh());

    $html = Blade::render(
        "@feature('api.access')\nAPI\n@elsefeature('reporting.export')\nREPORTING\n@endfeature"
    );

    // The first key is withheld, the second is held: Blade's derived else-if
    // makes the second branch win.
    expect($html)->toContain('REPORTING')
        ->and($html)->not->toContain('API');
});
