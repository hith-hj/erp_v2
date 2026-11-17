<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Actions\Users\ChangeOwnPassword;
use App\Models\Primary\User;

final class TenantPasswordService
{
    public function change(User $actor, array $data): void
    {
        app(ChangeOwnPassword::class)->handle($actor, $data);
    }
}
