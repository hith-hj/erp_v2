<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\DB;

final class MarkInboxRead
{
    public function handle(User $actor, array $ids): void
    {
        app(OperationalAccess::class)->authorize($actor, 'notifications.view');
        abort_if(count($ids) > 200, 422);
        DB::connection('operational')->table('inbox_notifications')->where('recipient_user_id', $actor->id)
            ->whereIn('id', $ids)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
