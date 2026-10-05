<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Central feature catalogue (Spec §5, §28)
|--------------------------------------------------------------------------
|
| The catalogue is documentation and a validation surface, not a dependency:
| grants reference a feature by its key, so the row may be deleted or renamed
| without breaking a tenant that already holds the grant. The last test pins
| that, because it is the property that makes the delete button safe to offer.
|
*/

use App\Models\Central\Feature;
use App\Models\Central\Plan;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
});

it('keeps the catalogue closed to guests', function () {
    $this->get($this->baseUrl.'/features')->assertRedirect();
});

it('lists the catalogue', function () {
    Feature::factory()->create([
        'key' => 'reporting.export',
        'name' => 'Export reports',
        'type' => 'bool',
    ]);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/features')
        ->assertOk()
        ->assertSee('reporting.export')
        ->assertSee('Export reports');
});

it('says so plainly when nothing is defined yet', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/features')
        ->assertOk()
        ->assertSee('No features defined yet.');
});

it('creates a feature', function () {
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/features', [
            'key' => 'api.access',
            'name' => 'API access',
            'description' => 'Reaches the platform over HTTP.',
            'type' => 'bool',
        ])
        ->assertRedirect($this->baseUrl.'/features');

    expect(Feature::findByKey('api.access'))->not->toBeNull();
});

it('refuses a duplicate key and a malformed one', function () {
    Feature::factory()->create(['key' => 'api.access']);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/features', ['key' => 'api.access', 'name' => 'Copy', 'type' => 'bool'])
        ->assertSessionHasErrors('key');

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/features', ['key' => 'Not A Key!', 'name' => 'Bad', 'type' => 'bool'])
        ->assertSessionHasErrors('key');

    expect(Feature::query()->count())->toBe(1);
});

it('updates a feature', function () {
    $feature = Feature::factory()->create(['key' => 'api.access', 'name' => 'Old name']);

    $this->actingAs($this->admin, 'central')
        ->put($this->baseUrl.'/features/'.$feature->id, [
            'name' => 'New name',
            'type' => 'quota',
        ])
        ->assertRedirect($this->baseUrl.'/features');

    $fresh = $feature->fresh();

    expect($fresh->name)->toBe('New name')
        ->and($fresh->type)->toBe('quota');
});

it('deletes a catalogue entry without breaking the plans that grant it', function () {
    $feature = Feature::factory()->create(['key' => 'reporting.export']);

    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $this->actingAs($this->admin, 'central')
        ->delete($this->baseUrl.'/features/'.$feature->id)
        ->assertRedirect($this->baseUrl.'/features');

    // The row is gone...
    expect(Feature::query()->count())->toBe(0)
        // ...and the grant still resolves, because a grant is a key in a JSON
        // blob rather than a foreign key.
        ->and($plan->fresh()->grants('reporting.export'))->toBeTrue();
});
