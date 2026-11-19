<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Central\Feedback;
use App\Models\Primary\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final class FeedbackService
{
    public function authorize(User $actor, string $ability): User
    {
        abort_unless(tenant()?->fresh()?->status === TenantStatus::ACTIVE, 403);
        $primary = tenant()->databases()->where('type', \App\Enums\DatabaseType::PRIMARY)
            ->where('status', \App\Enums\DatabaseStatus::ACTIVE)->first();
        abort_unless($primary !== null, 403);
        $expected = app(\App\Services\Database\TenantConnectionFactory::class)->make($primary);
        $connection = \Illuminate\Support\Facades\DB::connection('primary');
        foreach (['driver', 'database', 'host', 'port', 'username'] as $key) {
            abort_if(array_key_exists($key, $expected) && (string) $expected[$key] !== (string) $connection->getConfig($key), 403);
        }
        $current = User::query()->whereKey($actor->id)->where('is_active', true)->first();
        abort_unless($actor->is_active && ! $actor->trashed() && $current !== null, 403);
        Gate::forUser($current)->authorize($ability);

        return $current;
    }

    public function records(User $actor): LengthAwarePaginator
    {
        $this->authorize($actor, 'feedback.view');

        return Feedback::query()->where('tenant_id', tenant()->id)->where('reporter_id', $actor->id)
            ->latest()->orderByDesc('id')->paginate(20);
    }

    public function submit(User $actor, array $data): Feedback
    {
        return app(\App\Actions\Tenancy\SubmitFeedback::class)->handle($actor, $data);
    }
}
