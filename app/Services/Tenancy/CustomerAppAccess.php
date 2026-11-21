<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;

final class CustomerAppAccess
{
    public function partnerId(User $user, ?string $databaseId): ?string
    {
        if ($databaseId === null) {
            return null;
        }

        return DB::connection('primary')->table('customer_app_accounts')
            ->where('user_id', $user->id)->where('database_id', $databaseId)->value('partner_id');
    }
}
