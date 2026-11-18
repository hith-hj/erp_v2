<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Operational\OperationalModel;
use App\Models\Primary\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Used after the caller's resource and operational-context authorization. */
final class ArchivedDataAccess
{
    /**
     * @param  class-string<OperationalModel>  $model
     */
    public function query(User $actor, string $model): Builder
    {
        return $model::query()->when(
            Gate::forUser($actor->fresh())->allows('access-archived-data'),
            fn (Builder $query) => $query->withTrashed(),
        );
    }

    public function authorize(User $actor, OperationalModel $record): void
    {
        if ($record->trashed()) {
            Gate::forUser($actor->fresh())->authorize('access-archived-data');
        }
    }
}
