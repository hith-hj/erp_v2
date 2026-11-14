<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceResource;
use App\Models\Operational\Currency;
use App\Models\Operational\PartnerType;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataAccess;
use Illuminate\Validation\ValidationException;

final class ArchiveReferenceRecord
{
    public function handle(User $actor, ReferenceResource $resource, string $id, int $version): void
    {
        app(ReferenceDataAccess::class)->authorize($actor, $resource->value.'.delete');
        $class = $resource->model();
        $class::transactional(function () use ($class, $id, $version): void {
            $record = $class::query()->lockForUpdate()->findOrFail($id);
            if ($record instanceof \App\Models\Operational\Unit && $record->materialUnits()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['record' => __('A unit used by material conversions cannot be archived.')]);
            }
            if ($record instanceof Currency && $record->is_default) {
                throw ValidationException::withMessages(['record' => __('The default currency cannot be archived.')]);
            }
            if ($record instanceof PartnerType && $record->partners()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['record' => __('A partner type in use cannot be archived.')]);
            }
            $record->saveWithVersion($version);
            $record->delete();
        });
    }
}
