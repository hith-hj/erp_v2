<?php

declare(strict_types=1);

use App\Actions\Users\ChangeOwnPassword;
use App\Models\Primary\ActivityLog;
use App\Services\Auth\TenantPasswordService;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('password.localhost');
    create_tenant_primary_database($this->tenant);
    $this->user = create_tenant_user();
    $this->actingAs($this->user, 'tenant');
    $this->url = 'http://password.localhost/profile/password';
    $this->payload = ['current_password' => 'password', 'password' => 'replacement-password', 'password_confirmation' => 'replacement-password'];
    $this->openContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    };
    ($this->openContext)();
});

it('allows an ordinary actor to change only their own password and revokes only their sessions', function () {
    $other = create_tenant_user('other@example.test');
    $otherHash = $other->password;
    $table = DB::connection(config('session.connections.tenant'))->table(config('session.tables.tenant'));
    foreach ([['own', $this->tenant->id, $this->user->id], ['other', $this->tenant->id, $other->id], ['foreign', '01ARZ3NDEKTSV4RRFFQ69G5FAV', $this->user->id]] as [$id, $tenantId, $userId]) {
        $table->insert(['id' => $id, 'tenant_id' => $tenantId, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
    }
    $this->from('http://password.localhost/profile')->put($this->url, $this->payload + ['user_id' => $other->id])
        ->assertRedirect('http://password.localhost/login')->assertSessionHasNoErrors();
    $this->assertGuest('tenant');
    ($this->openContext)();
    expect(Hash::check('replacement-password', $this->user->fresh()->password))->toBeTrue()
        ->and($this->user->fresh()->remember_token)->not->toBeNull()
        ->and($other->fresh()->password)->toBe($otherHash)
        ->and($table->orderBy('id')->pluck('id')->all())->toBe(['foreign', 'other']);
    $audit = ActivityLog::where('action_type', 'user.password-changed')->sole();
    expect($audit->actor_id)->toBe($this->user->id)->and($audit->new_values)->toBe(['password_changed' => true])
        ->and(json_encode($audit->toArray()))->not->toContain('replacement-password')->not->toContain($this->user->fresh()->password);
    $this->post('http://password.localhost/login', ['email' => $this->user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post('http://password.localhost/login', ['email' => $this->user->email, 'password' => 'replacement-password'])->assertRedirect('http://password.localhost/dashboard');
});

it('rejects wrong current passwords without flashing secrets or changing credentials', function () {
    $hash = $this->user->password;
    $this->from('http://password.localhost/profile')->put($this->url, array_replace($this->payload, ['current_password' => 'wrong-password']))
        ->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password')
        ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    ($this->openContext)();
    expect($this->user->fresh()->password)->toBe($hash)->and(ActivityLog::count())->toBe(0);
});

it('validates confirmation strength and password reuse at the shared entry point', function () {
    foreach ([['password' => 'short', 'password_confirmation' => 'short'], ['password_confirmation' => 'mismatch'], ['password' => 'password', 'password_confirmation' => 'password']] as $changes) {
        expect(fn () => app(TenantPasswordService::class)->change($this->user, array_replace($this->payload, $changes)))
            ->toThrow(Illuminate\Validation\ValidationException::class);
    }
});

it('denies another actor and mismatched primary connection on direct calls', function () {
    $other = create_tenant_user('other@example.test');
    expect(fn () => app(ChangeOwnPassword::class)->handle($other, $this->payload))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $foreignTenant = create_tenant_with_domain('foreign-password.localhost');
    create_tenant_primary_database($foreignTenant);
    app(TenantContext::class)->setTenant($this->tenant);
    expect(fn () => app(ChangeOwnPassword::class)->handle($this->user, $this->payload))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('rolls back password and audit when session revocation fails', function () {
    $hash = $this->user->password;
    config(['session.tables.tenant' => 'missing_session_store_for_failure_test']);
    expect(fn () => app(TenantPasswordService::class)->change($this->user, $this->payload))->toThrow(Illuminate\Database\QueryException::class);
    expect($this->user->fresh()->password)->toBe($hash)->and(ActivityLog::count())->toBe(0);
});

it('throttles repeated password attempts', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->put($this->url, array_replace($this->payload, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
    }
    $this->put($this->url, $this->payload)->assertStatus(429);
});

it('rejects guests and inactive accounts', function () {
    $this->user->is_active = false;
    $this->user->save();
    $this->put($this->url, $this->payload)->assertRedirect('http://password.localhost/login');
    $this->put($this->url, $this->payload)->assertRedirect('/login');
});
