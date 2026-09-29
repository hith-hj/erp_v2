<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------|
| Central account screens — the targets of the top-nav profile drop-down.  |
|--------------------------------------------------------------------------|
*/

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
});

it('serves the central profile screen', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/profile')
        ->assertOk()
        ->assertSee($this->admin->name)
        ->assertSee($this->admin->email);
});

it('serves the central settings screen', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/settings')
        ->assertOk()
        ->assertSee('Settings');
});

it('exposes profile, settings and logout in the account menu', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee(route('central.profile'))
        ->assertSee(route('central.settings'))
        ->assertSee(route('central.logout'));
});

it('shows the initials of the signed-in user on the account menu toggle', function () {
    // "Central Admin" → "CA".
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('>CA</span>', false);
});
