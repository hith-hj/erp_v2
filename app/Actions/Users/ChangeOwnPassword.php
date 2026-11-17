<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\User;
use App\Services\Auth\PasswordChangeRules;
use App\Services\Database\TenantConnectionFactory;
use App\Services\Tenancy\TenantSessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ChangeOwnPassword
{
    public function handle(User $actor, array $input): void
    {
        $tenant = tenant()?->fresh();
        abort_unless($tenant?->status === TenantStatus::ACTIVE && Auth::guard('tenant')->id() === $actor->id, 403);
        $primary = $tenant->databases()->where('type', DatabaseType::PRIMARY)->where('status', DatabaseStatus::ACTIVE)->first();
        abort_unless($primary !== null, 403);
        $expected = app(TenantConnectionFactory::class)->make($primary);
        foreach (['driver', 'database', 'host', 'port', 'username'] as $key) {
            abort_if(array_key_exists($key, $expected) && (string) $expected[$key] !== (string) DB::connection('primary')->getConfig($key), 403);
        }
        $data = Validator::make($input, PasswordChangeRules::rules())->validate();
        DB::connection('primary')->transaction(function () use ($actor, $data, $tenant): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->is_active && ! $actor->trashed() && $user->is_active, 403);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => __('The current password is incorrect.')]);
            }
            $user->password = $data['password'];
            $user->remember_token = Str::random(60);
            $user->save();
            $entry = new ActivityLog([
                'actor_id' => $user->id, 'action_type' => 'user.password-changed',
                'actionable_type' => User::class, 'actionable_id' => $user->id,
                'old_values' => null, 'new_values' => ['password_changed' => true],
            ]);
            $entry->created_at = now();
            $entry->save();
            // Revoke before committing: a session-store failure must not leave a changed password with surviving sessions.
            app(TenantSessionManager::class)->revokeForUser($tenant, $user->id);
        });
    }
}
