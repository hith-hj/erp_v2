<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Account;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class ArchiveAccount
{
    public function handle(User $actor, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, 'accounts.delete');
        Account::transactional(function () use ($id, $version): void {
            $record = Account::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Accounting\AccountingReferenceGuard::class)->archive($record);
            $record->saveWithVersion($version);
            $record->delete();
        });
    }
}
