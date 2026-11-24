<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('manual.localhost');
    create_tenant_primary_database($this->tenant);
    $this->user = create_tenant_user('reader@manual.test');
    $this->url = 'http://manual.localhost/user-manual';
});

it('requires tenant authentication', function () {
    $this->get($this->url)->assertRedirect();
});

it('provides help without business permissions or operational database queries', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries) {
        if ($query->connectionName === 'operational') {
            $queries[] = $query->sql;
        }
    });
    $this->actingAs($this->user, 'tenant')->get($this->url)
        ->assertOk()->assertSee('User manual')->assertSee('Create purchases and sales')
        ->assertSee('Set up the Admin, Sales and Customers apps')
        ->assertSee('Publish customer products and process app orders')
        ->assertViewHas('sections', fn ($sections) => $sections->count() === 12);
    expect($queries)->toBe([]);
});

it('filters topics and handles empty results and invalid input', function () {
    $this->actingAs($this->user, 'tenant');
    $this->get($this->url.'?q=component')
        ->assertOk()->assertViewHas('sections', fn ($sections) => $sections->keys()->all() === ['manufacturing']);
    $this->get($this->url.'?q=unmatchedtopic')->assertOk()->assertSee('No matching topics.');
    $this->get($this->url.'?q%5B%5D=bad')->assertSessionHasErrors('q');
});

it('renders Arabic guidance and searches Arabic text', function () {
    $this->actingAs($this->user, 'tenant')->withSession(['locale' => 'ar'])
        ->get($this->url.'?q='.urlencode('المكونات'))
        ->assertOk()->assertSee('دليل المستخدم')->assertSee('العمل بالوصفات والإنتاج')
        ->assertViewHas('sections', fn ($sections) => $sections->keys()->all() === ['manufacturing']);
});
