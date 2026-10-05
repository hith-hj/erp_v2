<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Services\Plans\PlanFormInput;

/**
 * The `limits` / `features` half of a plan or subscription form request.
 *
 * Both screens submit the same two input arrays and need them normalised the
 * same way, so the conversion lives here rather than being written twice. The
 * rules themselves stay in each request, because a template's limits and a
 * tenant's overrides are validated by different owners.
 */
trait ResolvesPlanFormInput
{
    abstract protected function formInput(): PlanFormInput;

    /**
     * The submitted limits, with every blank key omitted.
     *
     * @return array<string, int|float>
     */
    public function limits(): array
    {
        return $this->formInput()->collectLimits($this->input('limits'));
    }

    /**
     * The submitted feature decisions, with every "inherit" key omitted.
     *
     * @param  array<int, string>  $allowedKeys
     * @return array<string, array{enabled: bool}>
     */
    public function features(array $allowedKeys): array
    {
        return $this->formInput()->collectFeatures($this->input('features'), $allowedKeys);
    }
}
