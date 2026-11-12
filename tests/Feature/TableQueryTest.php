<?php

declare(strict_types=1);

it('searches and sorts central lists with persistent pagination', function () {
    $this->actingAs(create_central_user(), 'central');
    App\Models\Central\Plan::factory()->create(['name' => 'Needle Alpha', 'slug' => 'needle.a']);
    App\Models\Central\Plan::factory()->create(['name' => 'Needle Zulu', 'slug' => 'needle.z']);
    App\Models\Central\Plan::factory()->create(['name' => 'Other', 'slug' => 'other']);
    $this->get('http://'.central_host().'/plans?search=Needle&sort=name&direction=desc&per_page=15')
        ->assertOk()->assertSeeInOrder(['Needle Zulu', 'Needle Alpha'])->assertDontSee('>Other<', false)
        ->assertViewHas('plans', fn ($rows) => $rows->total() === 2 && $rows->perPage() === 15);
});

it('rejects unknown sort columns directions and unbounded page sizes', function () {
    $this->actingAs(create_central_user(), 'central');
    $this->get('http://'.central_host().'/plans?sort=password&direction=sideways&per_page=100000')
        ->assertSessionHasErrors(['sort', 'direction', 'per_page']);
});
