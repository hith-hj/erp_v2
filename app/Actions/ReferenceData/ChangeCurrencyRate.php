<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Models\Operational\Currency;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataAccess;
use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ChangeCurrencyRate
{
    public function handle(User $actor, string $id, array $input): Currency
    {
        app(ReferenceDataAccess::class)->authorize($actor, 'currencies.change-rate');
        $data = Validator::make($input, ['rate_to_default' => ReferenceDataRules::rate(), 'version' => ['required', 'integer', 'min:1']])->validate();

        return Currency::transactional(function () use ($id, $data): Currency {
            $currency = Currency::query()->lockForUpdate()->findOrFail($id);
            if ($currency->is_default && ! preg_match('/^1(?:\.0{1,8})?$/', (string) $data['rate_to_default'])) {
                throw ValidationException::withMessages(['rate_to_default' => __('The default currency must have a rate of 1.')]);
            }
            $currency->rate_to_default = $data['rate_to_default'];
            $currency->saveWithVersion((int) $data['version']);

            return $currency;
        });
    }
}
