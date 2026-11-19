<?php

declare(strict_types=1);

use App\Models\Central\Feedback;
use App\Models\Primary\Role;
use Database\Seeders\Primary\RbacSeeder;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('feedback.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->user = create_tenant_user('reporter@feedback.test');
    $this->user->roles()->attach(Role::where('name', 'data-entry')->sole());
    $this->actingAs($this->user, 'tenant');
    $this->url = 'http://feedback.localhost/feedback';
    $this->data = ['kind' => 'bug', 'subject' => 'Unexpected result', 'description' => '<script>alert(1)</script>'];
});

it('accepts feedback without an operational database and ignores spoofed ownership and status', function () {
    $this->post($this->url, $this->data + ['tenant_id' => 'wrong', 'reporter_id' => 'wrong', 'status' => 'resolved'])
        ->assertRedirect()->assertSessionHas('status');
    $record = Feedback::sole();
    expect($record->tenant_id)->toBe($this->tenant->id)->and($record->reporter_id)->toBe($this->user->id)
        ->and($record->status)->toBe('open')->and($record->reporter_email)->toBe($this->user->email);
    $this->get($this->url)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
});

it('shows only the current users submissions within the current tenant', function () {
    $this->post($this->url, $this->data)->assertRedirect();
    $base = Feedback::sole()->getAttributes();
    unset($base['id'], $base['created_at'], $base['updated_at']);
    Feedback::create(array_replace($base, ['reporter_id' => (string) Illuminate\Support\Str::ulid(), 'subject' => 'Private colleague report']));
    $otherTenant = create_tenant_with_domain('other-feedback.localhost');
    Feedback::create(array_replace($base, ['tenant_id' => $otherTenant->id, 'subject' => 'Private tenant report']));
    $this->get($this->url)->assertOk()->assertSee('Unexpected result')->assertDontSee('Private colleague report')->assertDontSee('Private tenant report');
});

it('validates input and enforces permissions independently of authentication', function () {
    $this->post($this->url, ['kind' => 'other', 'subject' => str_repeat('x', 161)])->assertSessionHasErrors(['kind', 'subject', 'description']);
    $this->user->roles()->detach();
    $this->get($this->url)->assertForbidden();
    $this->post($this->url, $this->data)->assertForbidden();
    expect(Feedback::count())->toBe(0);
});

it('makes feedback available to central administrators and tracks their status changes', function () {
    $this->post($this->url, $this->data)->assertRedirect();
    $record = Feedback::sole();
    $centralUrl = 'http://'.central_host().'/feedback';
    $this->get($centralUrl)->assertRedirect();
    $this->actingAs(create_central_user(), 'central');
    $this->get($centralUrl)->assertOk()->assertSee('Unexpected result')->assertSee($this->user->email);
    $this->patch($centralUrl.'/'.$record->id, ['status' => 'resolved'])->assertRedirect();
    expect($record->fresh()->status)->toBe('resolved');
    $this->patch($centralUrl.'/'.$record->id, ['status' => 'invalid'])->assertSessionHasErrors('status');
    $this->get($centralUrl.'?status=open')->assertOk()->assertDontSee('Unexpected result');
    $this->get($this->url)->assertOk()->assertSee('Resolved');
});

it('renders the feedback form in Arabic', function () {
    $this->withSession(['locale' => 'ar'])->get($this->url)->assertOk()->assertSee('الإبلاغ عن خطأ أو اقتراح');
});
