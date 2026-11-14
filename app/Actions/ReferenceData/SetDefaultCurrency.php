<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Models\Operational\Currency;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataAccess;
use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SetDefaultCurrency
{
    public function handle(User $actor, string $id, array $input): void
    {
        app(ReferenceDataAccess::class)->authorize($actor, 'currencies.set-default');
        $data = Validator::make($input, [
            'rates' => ['required', 'array', 'min:1'],
            'rates.*' => ['required', 'array:rate,version'],
            'rates.*.rate' => ReferenceDataRules::rate(),
            'rates.*.version' => ['required', 'integer', 'min:1'],
        ])->validate();
        Currency::transactional(function () use ($id, $data): void {
            $currencies = Currency::query()->orderBy('id')->lockForUpdate()->get();
            $target = $currencies->firstWhere('id', $id);
            abort_if($target === null, 404);
            $expected = $currencies->modelKeys();
            $supplied = array_keys($data['rates']);
            sort($expected);
            sort($supplied);
            if ($expected !== $supplied || ! preg_match('/^1(?:\.0{1,8})?$/', (string) $data['rates'][$id]['rate'])) {
                throw ValidationException::withMessages(['rates' => __('Supply a rate for every currency and a rate of 1 for the new default.')]);
            }
            // Clear the occupied unique slot before assigning the new default.
            // Every supplied version is checked before any business write.
            foreach ($currencies as $currency) {
                if ((int) $currency->version !== (int) $data['rates'][$currency->id]['version']) {
                    throw ValidationException::withMessages(['rates' => __('Reference data changed. Reload and try again.')]);
                }
            }
            $ordered = $currencies->sortBy(fn (Currency $currency): int => $currency->is_default ? 0 : 1);
            foreach ($ordered as $currency) {
                $currency->default_slot = null;
                $currency->rate_to_default = $data['rates'][$currency->id]['rate'];
                $currency->saveWithVersion((int) $data['rates'][$currency->id]['version']);
            }
            $target->default_slot = 1;
            $target->saveWithVersion((int) $target->version);
        });
    }
}
