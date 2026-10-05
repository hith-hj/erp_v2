<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Enums\PlanLimit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Turns a submitted plan / subscription form into the two JSON blobs.
 *
 * Shared by {@see \App\Http\Controllers\Central\PlanController} (a template's
 * own declarations) and {@see \App\Http\Controllers\Central\SubscriptionController}
 * (one tenant's departures from it), because the rule that keeps those blobs
 * readable is the same in both:
 *
 * **an absent key means "inherit", so it is omitted — never stored as null or
 * as false.** A stored null would turn "this template says nothing" into "this
 * template says zero"; a stored false would turn "inherit whatever the parent
 * grants" into "denied". Both are different entitlements, and both fail
 * silently.
 */
trait CollectsPlanFormInput
{
    /**
     * Read a form array defensively: a crafted request can post a scalar under
     * a name the form uses for an array.
     *
     * @return array<string, mixed>|null
     */
    protected function arrayInput(Request $request, string $key): ?array
    {
        $value = $request->input($key);

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $submitted
     * @return array<string, int|float>
     */
    protected function collectLimits(?array $submitted): array
    {
        $submitted ??= [];

        $this->rejectUnknownLimitKeys($submitted);

        $limits = [];

        foreach (PlanLimit::keys() as $key) {
            $value = $submitted[$key] ?? null;

            if ($value === null || $value === '') {
                // Blank says nothing about this limit, which is inheritance.
                continue;
            }

            $limits[$key] = PlanLimit::coerceNumber((string) $value);
        }

        return $limits;
    }

    /**
     * @param  array<string, mixed>|null  $submitted
     * @param  array<int, string>  $allowedKeys
     * @return array<string, array{enabled: bool}>
     */
    protected function collectFeatures(?array $submitted, array $allowedKeys): array
    {
        $submitted ??= [];

        $unknown = array_diff(array_keys($submitted), $allowedKeys);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'features' => 'Unknown feature key(s): '.implode(', ', $unknown)
                    .'. Add them to the feature catalogue first.',
            ]);
        }

        $features = [];

        foreach ($allowedKeys as $key) {
            $decision = $submitted[$key] ?? null;

            if ($decision === null || $decision === '') {
                // "inherit" — the key is omitted so the parent template's
                // decision still applies.
                continue;
            }

            $features[$key] = ['enabled' => filter_var($decision, FILTER_VALIDATE_BOOLEAN)];
        }

        return $features;
    }

    /**
     * @param  array<string, mixed>  $submitted
     */
    private function rejectUnknownLimitKeys(array $submitted): void
    {
        try {
            // `assertKnownKeys()` takes the blob and applies `array_keys()`
            // itself — passing the keys in would hand it `[0, 1, …]` and every
            // real limit key would read as unknown.
            PlanLimit::assertKnownKeys($submitted);
        } catch (InvalidArgumentException $e) {
            // A crafted request must not reach the blob as a 500: an unknown
            // limit key would override a limit that nothing reads.
            throw ValidationException::withMessages(['limits' => $e->getMessage()]);
        }
    }
}
