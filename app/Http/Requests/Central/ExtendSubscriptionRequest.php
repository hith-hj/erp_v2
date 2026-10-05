<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * The three ways a subscription is widened **on top of** its binding, without
 * moving it (Spec §35).
 *
 * Overrides replace a limit outright; extensions add to it. That split is why a
 * limit extension is validated as a positive delta: an additive grant can never
 * push an effective limit to zero or below, which would read as "full" to every
 * guard that compares a count against it.
 *
 * The shared `ends_at` / `reason` pair is what makes a grant *temporary* and
 * *auditable*: a time extension always expires, and the reason is the note an
 * operator leaves behind.
 */
abstract class ExtendSubscriptionRequest extends FormRequest
{
    /**
     * The rules specific to this kind of extension.
     *
     * @return array<string, mixed>
     */
    abstract protected function extensionRules(): array;

    final public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    final public function rules(): array
    {
        return [
            ...$this->extensionRules(),
            'ends_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * An empty date field means the grant never expires.
     *
     * Returns `CarbonInterface` because that is what
     * {@see \App\Services\Plans\SubscriptionManager} accepts, and because the
     * subscription's own dates are immutable casts.
     */
    final public function endsAt(): ?CarbonInterface
    {
        $value = $this->input('ends_at');

        return $value === null || $value === '' ? null : Carbon::parse($value);
    }

    final public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) && $reason !== '' ? $reason : null;
    }
}
