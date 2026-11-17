<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceResource;
use App\Models\Operational\Currency;
use App\Models\Operational\OperationalModel;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerDetail;
use App\Models\Operational\PartnerType;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveReferenceRecord
{
    public function handle(User $actor, ReferenceResource $resource, array $input, ?string $id = null): OperationalModel
    {
        app(OperationalAccess::class)->authorize($actor, $resource->value.'.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, ReferenceDataRules::rules($resource, $id))->validate();
        $class = $resource->model();

        try {
            return $class::transactional(function () use ($class, $data, $id, $actor): OperationalModel {
                $record = $id === null ? new $class : $class::query()->lockForUpdate()->findOrFail($id);
                $attributes = Arr::except($data, ['version', 'details', 'type_ids']);
                if ($record instanceof Currency && $id === null && ! Currency::query()->exists()) {
                    if (! preg_match('/^1(?:\.0{1,8})?$/', (string) $data['rate_to_default'])) {
                        throw ValidationException::withMessages(['rate_to_default' => __('The first currency must have a rate of 1.')]);
                    }
                    $record->default_slot = 1;
                }
                if ($record instanceof PartnerType && $record->exists && ($attributes['code'] ?? $record->code) !== $record->code
                    && (\App\Models\Operational\TradeDocument::withTrashed()->whereIn('partner_id', $record->partners()->select('partners.id'))->exists()
                        || \App\Models\Operational\PartnerCashEntry::withTrashed()->whereIn('partner_id', $record->partners()->select('partners.id'))->exists())) {
                    throw ValidationException::withMessages(['code' => __('A classification code referenced by trade history cannot be changed.')]);
                }
                $record->fill($attributes);
                if ($id === null) {
                    $record->save();
                } else {
                    $record->saveWithVersion((int) $data['version']);
                }

                if ($record instanceof Partner) {
                    $types = PartnerType::query()->whereKey($data['type_ids'])->lockForUpdate()->get();
                    if ($types->count() !== count($data['type_ids'])) {
                        throw ValidationException::withMessages(['type_ids' => __('Select available partner types.')]);
                    }
                    foreach (['purchase' => 'vendor', 'sale' => 'customer'] as $kind => $code) {
                        if ((\App\Models\Operational\TradeDocument::withTrashed()->where('partner_id', $record->id)->where('kind', $kind)->exists()
                            || \App\Models\Operational\PartnerCashEntry::withTrashed()->where('partner_id', $record->id)->where('role', $code)->exists())
                            && ! $types->contains(fn ($type) => mb_strtolower($type->code) === $code)) {
                            throw ValidationException::withMessages(['type_ids' => __('Partner classifications referenced by trade history must be retained.')]);
                        }
                    }
                    $existing = $record->types()->pluck('partner_types.id')->all();
                    $sync = [];
                    foreach ($data['type_ids'] as $typeId) {
                        $sync[$typeId] = in_array($typeId, $existing, true) ? [] : ['id' => (string) Str::ulid()];
                    }
                    $record->types()->sync($sync);
                    $newTypes = $data['type_ids'];
                    sort($existing);
                    sort($newTypes);
                    if ($existing !== $newTypes) {
                        $audit = new ActivityLog([
                            'action_type' => 'partner_types_changed',
                            'actionable_type' => Partner::class,
                            'actionable_id' => $record->id,
                            'operational_database_ulid' => operationalDatabase()->id,
                            'actor_id' => $actor->id,
                            'old_values' => ['type_ids' => $existing],
                            'new_values' => ['type_ids' => $newTypes],
                        ]);
                        $audit->created_at = now();
                        $audit->save();
                    }
                    $details = $record->details()->first() ?? new PartnerDetail;
                    $details->partner_id = $record->id;
                    $details->fill(array_replace(array_fill_keys(['first_name', 'last_name', 'email', 'phone', 'address', 'tax_number', 'notes'], null), $data['details']));
                    $details->save();
                }

                return $record->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$resource->hasCode() ? 'code' : 'name' => __('The name or code is already reserved or another user changed the reference data. Reload and try again.')]);
        }
    }
}
