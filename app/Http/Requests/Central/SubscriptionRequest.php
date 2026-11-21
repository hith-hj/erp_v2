<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Http\Requests\Concerns\ResolvesPlanFormInput;
use App\Models\Central\Plan;
use App\Services\Plans\FeatureRegistry;
use App\Services\Plans\PlanFormInput;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Bind (or re-bind) a tenant to a plan with its own term and overrides.
 *
 * This **re-binds**: it supersedes the current subscription with a new plan,
 * term and overrides, keeping the old row as history. Extensions are separate
 * operations — see {@see ExtendSubscriptionTimeRequest} and friends — because
 * selling a few extra days is not the same decision as changing plans.
 */
final class SubscriptionRequest extends FormRequest
{
    use ResolvesPlanFormInput;

    protected function formInput(): PlanFormInput
    {
        return app(PlanFormInput::class);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'string', Rule::exists(Plan::class, 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', Rule::in(['0', '1'])],
        ];
    }

    public function plan(): Plan
    {
        return Plan::query()->findOrFail($this->input('plan_id'));
    }

    /**
     * An empty date field means "no bound", which for `ends_at` is perpetual —
     * so it has to stay null rather than collapsing to today.
     *
     * Typed on `CarbonInterface` because that is what
     * {@see \App\Services\Plans\SubscriptionManager::assign()} accepts.
     */
    public function startsAt(): ?CarbonInterface
    {
        return $this->dateOrNull('starts_at');
    }

    public function endsAt(): ?CarbonInterface
    {
        return $this->dateOrNull('ends_at');
    }

    /**
     * Every feature key a plan may grant.
     *
     * @return array<int, string>
     */
    public function featureKeys(): array
    {
        return FeatureRegistry::keys();
    }

    /**
     * @return array<string, int|float>
     */
    public function limitOverrides(): array
    {
        return $this->limits();
    }

    /**
     * @return array<string, bool>
     */
    public function featureOverrides(): array
    {
        return array_map(fn (array $feature): bool => $feature['enabled'], $this->features($this->featureKeys()));
    }

    /**
     * Read a submitted date, treating an empty field as "no bound".
     *
     * Named `dateOrNull` rather than `date` because `Request::date()` already
     * exists with a different meaning (a date *format*), and shadowing it here
     * would silently change what every other `date()`-style helper resolves to.
     */
    private function dateOrNull(string $key): ?CarbonInterface
    {
        $value = $this->input($key);

        return $value === null || $value === '' ? null : Carbon::parse($value);
    }
}
