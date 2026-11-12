<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Services\Plans\FeatureRegistry;
use Illuminate\Validation\Rule;

/**
 * Grant one catalogue feature on top of the binding, without rebinding the
 * tenant to a plan that carries it.
 */
final class ExtendSubscriptionFeatureRequest extends ExtendSubscriptionRequest
{
    /**
     * @return array<string, mixed>
     */
    protected function extensionRules(): array
    {
        return [
            // Constrained to the catalogue: a typo here would grant a feature
            // that nothing can ever refer to again.
            'feature_key' => ['required', 'string', Rule::in(
                FeatureRegistry::keys()
            )],
        ];
    }

    public function featureKey(): string
    {
        return (string) $this->input('feature_key');
    }
}
