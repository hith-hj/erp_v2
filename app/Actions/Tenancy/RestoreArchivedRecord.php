<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Exceptions\StaleRecordException;
use App\Models\Primary\User;
use App\Services\Tenancy\RecycleBin;
use Illuminate\Validation\ValidationException;

final class RestoreArchivedRecord
{
    public function handle(User $actor, string $resource, string $id, int $version): void
    {
        $bin = app(RecycleBin::class);
        // Immutable resources have no update ability; reject before looking up records.
        $definition = $bin->authorize($actor, $resource);
        if (! $definition[4]) {
            throw ValidationException::withMessages(['record' => __('recycle.immutable')]);
        }
        $bin->authorize($actor, $resource, true);
        $model = $definition[0];
        $model::transactional(function () use ($bin, $model, $id, $version): void {
            $record = $model::onlyTrashed()->lockForUpdate()->findOrFail($id);
            if ((int) $record->version !== $version) {
                throw StaleRecordException::for($model, $id, $version, (int) $record->version);
            }
            foreach ($bin->restorationDependencies($record) as [$class, $dependency]) {
                if ($dependency !== null && $class::query()->whereKey($dependency)->lockForUpdate()->first() === null) {
                    throw ValidationException::withMessages(['record' => __('recycle.dependencies')]);
                }
            }
            // restore() preserves model restoring/restored events, auditing and version increments.
            $record->restore();
        });
    }
}
