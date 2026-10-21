<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Models\Central\Feature;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;

/**
 * Builds the read models behind the central plan and subscription screens
 * (Spec §5, §28, §35).
 *
 * Views receive finished rows rather than a bag of models they have to reduce
 * themselves: the difference between "what the template says" and "what this
 * tenant actually gets" is a *product* of four sources, and computing it in a
 * Blade template is how a screen ends up quietly showing the wrong number.
 */
final class PlanPresenter
{
    public function __construct(private PlanResolver $resolver) {}

    /**
     * Everything the plan create/edit form needs.
     *
     * @return array<string, mixed>
     */
    public function formData(?Plan $plan = null): array
    {
        // Only the template itself leaves the parent picker. A descendant stays
        // in and is refused on submit with an explanation, because hiding every
        // ancestor as well would also block the valid re-parenting of a → c.
        $parents = Plan::query();

        if ($plan !== null) {
            $parents->whereKeyNot($plan->id);
        }

        return [
            'plan' => $plan,
            'limitKeys' => PlanLimit::cases(),
            'featureKeys' => $this->featureKeys($plan),
            'catalogue' => Feature::query()->orderBy('key')->get(),
            'parentOptions' => $parents->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /**
     * Every feature key a form must offer, plus the whole catalogue.
     *
     * @return array<int, string>
     */
    public function featureKeys(?Plan $plan = null): array
    {
        $catalogue = Feature::query()->orderBy('key')->pluck('key')->all();

        // Keys already declared on the template are kept even when their
        // catalogue row has since been deleted: a grant outlives its
        // documentation, and a save must never silently drop one.
        return array_values(array_unique([
            ...$catalogue,
            ...array_keys($plan?->features() ?? []),
        ]));
    }

    /**
     * Plans offered for binding.
     *
     * Retired ones stay in the list, labelled: a tenant is often still bound to
     * one, and hiding it would make the screen unreadable for exactly the
     * tenants who need it. They simply leave the assign picker elsewhere.
     *
     * @return array<string, string>
     */
    public function planOptions(): array
    {
        return Plan::query()->orderBy('name')->get()
            ->mapWithKeys(fn (Plan $plan): array => [
                $plan->id => $plan->is_active ? $plan->name : $plan->name.' ('.__('retired').')',
            ])
            ->all();
    }

    /**
     * One row per limit that anything actually constrains.
     *
     * The reason the subscription screen exists is the *difference*, so each row
     * carries the template value, the negotiated override, what live extensions
     * added, and the number the guards will actually compare against. Rows
     * nothing mentions are left out rather than shown as a column of zeroes.
     *
     * @return array<int, array{label: string, key: string, template: int|float|null, override: int|float|null, delta: int, effective: int|float|null}>
     */
    public function limitRows(
        Tenant $tenant,
        ?TenantSubscription $subscription,
        ?Plan $plan,
    ): array {
        $effective = $this->resolver->resolve($tenant)->limits();

        $rows = [];

        foreach (PlanLimit::cases() as $limit) {
            $key = $limit->value;

            $template = $plan?->limit($limit);
            $override = $subscription?->overrides_json[$key] ?? null;
            $delta = $this->liveExtensionTotal($subscription, $key);
            $value = $effective[$key] ?? null;

            if ($template === null && $override === null && $delta === 0 && $value === null) {
                continue;
            }

            $rows[] = [
                'label' => __(ucfirst(str_replace('_', ' ', $key))),
                'key' => $key,
                'template' => $template,
                'override' => $override,
                'delta' => $delta,
                'effective' => $value,
            ];
        }

        return $rows;
    }

    /**
     * What live `limit` extensions currently add to one key.
     */
    private function liveExtensionTotal(?TenantSubscription $subscription, string $limitKey): int
    {
        if ($subscription === null) {
            return 0;
        }

        return (int) $subscription->extensions()
            ->ofKind(ExtensionKind::LIMIT)
            ->activeAt(now())
            ->where('limit_key', $limitKey)
            ->sum('limit_delta');
    }
}
