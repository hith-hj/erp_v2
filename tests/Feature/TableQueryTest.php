<?php

declare(strict_types=1);

it('searches and sorts central lists with persistent pagination', function () {
    $this->actingAs(create_central_user(), 'central');
    App\Models\Central\Feature::factory()->create(['name' => 'Needle Alpha', 'key' => 'needle.a']);
    App\Models\Central\Feature::factory()->create(['name' => 'Needle Zulu', 'key' => 'needle.z']);
    App\Models\Central\Feature::factory()->create(['name' => 'Other', 'key' => 'other']);
    $this->get('http://'.central_host().'/features?search=Needle&sort=name&direction=desc&per_page=15')
        ->assertOk()->assertSeeInOrder(['Needle Zulu', 'Needle Alpha'])->assertDontSee('>Other<', false)
        ->assertViewHas('features', fn ($rows) => $rows->total() === 2 && $rows->perPage() === 15);
});

it('rejects unknown sort columns directions and unbounded page sizes', function () {
    $this->actingAs(create_central_user(), 'central');
    $this->get('http://'.central_host().'/features?sort=password&direction=sideways&per_page=100000')
        ->assertSessionHasErrors(['sort', 'direction', 'per_page']);
});
