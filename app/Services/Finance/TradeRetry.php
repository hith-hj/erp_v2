<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\OperationalModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class TradeRetry
{
    /** @param class-string<OperationalModel> $class */
    public function run(string $class, string $key, string $fingerprint, callable $work): OperationalModel
    {
        try {
            return $work();
        } catch (UniqueConstraintViolationException) {
            $existing = $class::query()->where('request_key', $key)->first();
            if ($existing !== null && hash_equals($existing->fingerprint, $fingerprint)) {
                return $existing;
            }
            throw ValidationException::withMessages(['request_key' => __('The request key conflicts with another operation. Reload and try again.')]);
        }
    }
}
