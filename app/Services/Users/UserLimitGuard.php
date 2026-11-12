<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Enums\PlanLimit;
use App\Models\Central\Tenant;
use App\Models\Primary\User;
use App\Services\Plans\PlanResolver;
use Illuminate\Validation\ValidationException;

final class UserLimitGuard
{
    public function __construct(private PlanResolver $plans) {}

    /** Call inside the primary transaction, after locking the admin role. */
    public function assertCanCreate(Tenant $tenant): void
    {
        $plan = $this->plans->resolve($tenant);
        if (! $plan->isSubscribed() || ! $plan->allowsWrite()) {
            throw ValidationException::withMessages([
                'user' => __('An active subscription is required to add users.'),
            ]);
        }

        $limit = $plan->limit(PlanLimit::MAX_USERS_ALLOWED);
        if ($limit !== null && User::query()->count() >= $limit) {
            throw ValidationException::withMessages([
                'user' => __('User limit reached: this subscription allows :limit users, including inactive users and administrators.', ['limit' => $limit]),
            ]);
        }
    }
}
