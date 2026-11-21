<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\DTO\CreateTenantDTO;
use App\Enums\AppChannel;
use App\Enums\DatabaseDriver;
use App\Http\Requests\Concerns\ValidatesTenantDomain;
use App\Models\Central\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Provision a brand-new tenant (Spec §20, Step 11.3).
 *
 * The subscription's term rides along with the tenant: a contract that starts
 * in six months should not have to be edited in afterwards to stop looking like
 * a perpetual subscription.
 */
final class StoreTenantRequest extends FormRequest
{
    use ValidatesTenantDomain;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge($this->domainRules(), [
            'name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:8', 'max:255'],
            'plan' => ['nullable', 'string', 'max:64'],
            'driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            'operational_database_driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            'plan_starts_at' => ['nullable', 'date_format:Y-m-d'],
            'plan_ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:plan_starts_at'],
            'app_features' => ['nullable', 'array:'.implode(',', array_column(AppChannel::cases(), 'value'))],
            'app_features.*' => ['nullable', Rule::in(['0', '1'])],
        ]);
    }

    /**
     * The provisioning input, with the plan resolved and the host normalised.
     *
     * @throws ValidationException when no plan is available to bind
     */
    public function toDto(): CreateTenantDTO
    {
        $plan = $this->resolvePlan();

        $driver = $this->input('driver') ?? DatabaseDriver::SQLITE->value;
        $appOverrides = [];
        foreach ($this->validated('app_features') ?? [] as $channel => $decision) {
            if ($decision !== null) {
                $appOverrides[AppChannel::from($channel)->feature()] = (string) $decision === '1';
            }
        }

        return new CreateTenantDTO(
            tenantName: (string) $this->input('name'),
            // The host is normalized exactly like tenant identification will
            // normalize it later, so the new domain matches immediately.
            domain: normalize_host((string) $this->input('domain')),
            adminEmail: (string) $this->input('admin_email'),
            adminPassword: (string) $this->input('admin_password'),
            planId: (string) $plan->id,
            primaryDriver: $driver,
            operationalDriver: $this->input('operational_database_driver') ?? DatabaseDriver::SQLITE->value,
            planStartsAt: $this->input('plan_starts_at'),
            planEndsAt: $this->input('plan_ends_at'),
            planFeatureOverrides: $appOverrides,
        );
    }

    /**
     * Resolve the plan to assign: an explicit choice, else the seeded
     * system-default plan.
     */
    private function resolvePlan(): Plan
    {
        $planId = $this->input('plan');

        $plan = $planId === null
            ? Plan::query()->systemDefault()->first()
            : Plan::query()->find($planId);

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => __('No plan is available to provision this tenant.'),
            ]);
        }

        return $plan;
    }
}
