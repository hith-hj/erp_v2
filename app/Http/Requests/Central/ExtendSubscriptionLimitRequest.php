<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Enums\PlanLimit;
use Illuminate\Validation\Rule;

/**
 * Raise one limit without renegotiating it outright.
 */
final class ExtendSubscriptionLimitRequest extends ExtendSubscriptionRequest
{
    /**
     * @return array<string, mixed>
     */
    protected function extensionRules(): array
    {
        return [
            'limit_key' => ['required', 'string', Rule::in(PlanLimit::keys())],
            // Additive only: a negative "extension" is a renegotiation, which
            // is what an override is for — and it could take a limit below the
            // usage it is compared against, which every guard reads as "full".
            'delta' => ['required', 'integer', 'min:1'],
        ];
    }

    public function limitKey(): string
    {
        return (string) $this->input('limit_key');
    }

    public function delta(): int
    {
        return (int) $this->input('delta');
    }
}
