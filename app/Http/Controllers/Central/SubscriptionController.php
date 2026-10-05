<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Http\Controllers\Concerns\CollectsPlanFormInput;
use App\Http\Controllers\Controller;
use App\Models\Central\Feature;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use App\Services\Plans\PlanResolver;
use App\Services\Plans\SubscriptionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Central management of one tenant's subscription (Spec §35).
 *
 * Every write here goes through {@see SubscriptionManager}, the sole writer of
 * subscription state — which is what keeps "a tenant is bound to at most one
 * plan" true no matter which screen did the binding. This controller never
 * creates or updates a `TenantSubscription` itself.
 *
 * Two kinds of change are deliberately separate operations rather than one
 * form with a mode switch:
 *
 *  - `store()` **re-binds** the tenant: it supersedes the current row with a
 *    new plan, term and overrides. The old row is kept as history.
 *  - `extend*()` records an extension **on top of** the binding, without moving
 *    it — how a few extra days or a one-off feature are sold without implying
 *    the customer changed plans.
 *
 * Overrides replace a limit outright; extensions add to it. That split is why a
 * limit extension is validated as a positive delta: an additive grant can
 * never push an effective limit to zero or below, which would read as "full"
 * to every guard that compares a count against it.
 */
final class SubscriptionController extends Controller
{
    use CollectsPlanFormInput;

    public function __construct(
        private SubscriptionManager $manager,
        private PlanResolver $resolver,
    ) {}

    public function show(string $tenant): View
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $subscription = $tenant->currentSubscription();
        $plan = $subscription?->plan;

        // Resolved, never read off the template: this screen exists to show the
        // difference between what a plan says and what this tenant gets.
        $effective = $this->resolver->resolve($tenant);

        return view('central.subscriptions.show', [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'plan' => $plan,
            'effective' => $effective,
            'limitRows' => $this->limitRows($tenant, $subscription, $plan),
            'planOptions' => $this->planOptions(),
            'limitKeys' => PlanLimit::cases(),
            'featureKeys' => Feature::query()->orderBy('key')->pluck('key')->all(),
            'extensions' => $subscription?->extensions()->orderByDesc('starts_at')->get() ?? collect(),
            'history' => $tenant->subscriptions()->orderByDesc('starts_at')->get(),
        ]);
    }

    /**
     * Bind (or re-bind) the tenant to a plan with its own term and overrides.
     */
    public function store(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            'plan_id' => ['required', 'string', Rule::exists(Plan::class, 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $plan = Plan::query()->findOrFail($validated['plan_id']);
        $featureKeys = Feature::query()->orderBy('key')->pluck('key')->all();

        $this->manager->assign(
            $tenant,
            $plan,
            startsAt: $this->date($validated['starts_at'] ?? null),
            endsAt: $this->date($validated['ends_at'] ?? null),
            overrides: $this->collectLimits($this->arrayInput($request, 'limits')),
            featureOverrides: $this->collectFeatures($this->arrayInput($request, 'features'), $featureKeys),
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', 'Tenant "'.$tenant->name.'" is now bound to "'.$plan->name.'".');
    }

    /**
     * Add days to the paid term without touching the binding.
     */
    public function extendTime(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            'extra_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'ends_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        // "Extra days" must not silently become a *perpetual* extension: a time
        // extension with no end date makes the whole subscription perpetual.
        // So the new date is derived from the current one — and a subscription
        // that is already perpetual simply stays that way.
        $current = $tenant->currentSubscription();

        $endsAt = $this->date($validated['ends_at'] ?? null)
            ?? $current?->effectiveEnd()?->addDays((int) $validated['extra_days']);

        $this->manager->extendTime(
            $tenant,
            (int) $validated['extra_days'],
            $endsAt,
            $validated['reason'] ?? null,
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', 'Term extended by '.$validated['extra_days'].' day(s).');
    }

    /**
     * Grant one catalogue feature on top of the binding, without rebinding the
     * tenant to a plan that carries it.
     */
    public function extendFeature(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            // Constrained to the catalogue: a typo here would grant a feature
            // that nothing can ever refer to again.
            'feature_key' => ['required', 'string', Rule::in($this->featureKeys())],
            'ends_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->extendFeature(
            $tenant,
            $validated['feature_key'],
            $this->date($validated['ends_at'] ?? null),
            $validated['reason'] ?? null,
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', 'Feature "'.$validated['feature_key'].'" granted on top of the plan.');
    }

    /**
     * Raise one limit without renegotiating it outright.
     */
    public function extendLimit(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $validated = $request->validate([
            'limit_key' => ['required', 'string', Rule::in(PlanLimit::keys())],
            // Additive only: a negative "extension" is a renegotiation, which
            // is what an override is for — and it could take a limit below the
            // usage it is compared against, which every guard reads as "full".
            'delta' => ['required', 'integer', 'min:1'],
            'ends_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->extendLimit(
            $tenant,
            $validated['limit_key'],
            (int) $validated['delta'],
            $this->date($validated['ends_at'] ?? null),
            $validated['reason'] ?? null,
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', 'Limit "'.$validated['limit_key'].'" raised by '.$validated['delta'].'.');
    }

    /**
     * End the subscription now. The row is kept — it is the billing history —
     * and the tenant keeps reading whatever it already had.
     */
    public function cancel(string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->cancel($tenant);

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', 'Subscription cancelled. The tenant is now read-only.');
    }

    /**
     * One row per limit that anything actually constrains.
     *
     * The reason this screen exists is the *difference*, so each row carries the
     * template value, the negotiated override, what live extensions added, and
     * the number the guards will actually compare against. Rows nothing
     * mentions are left out rather than shown as a column of zeroes.
     *
     * @return array<int, array{label: string, key: string, template: int|float|null, override: int|float|null, delta: int, effective: int|float|null}>
     */
    private function limitRows(Tenant $tenant, ?TenantSubscription $subscription, ?Plan $plan): array
    {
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
                'label' => ucfirst(str_replace('_', ' ', $key)),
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

    /**
     * Plans offered for binding.
     *
     * Retired ones stay in the list, labelled: a tenant is often still bound to
     * one, and hiding it would make the screen unreadable for exactly the
     * tenants who need it. They simply leave the assign picker elsewhere.
     *
     * @return array<string, string>
     */
    private function planOptions(): array
    {
        return Plan::query()->orderBy('name')->get()
            ->mapWithKeys(fn (Plan $plan): array => [
                $plan->id => $plan->is_active ? $plan->name : $plan->name.' (retired)',
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function featureKeys(): array
    {
        return Feature::query()->orderBy('key')->pluck('key')->all();
    }

    /**
     * Changing a tenant that has no subscription is a mistake, not a crash:
     * the manager would refuse, and a refusal has to read as an explanation
     * rather than a 500.
     */
    private function nothingToChange(Tenant $tenant): RedirectResponse
    {
        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('error', 'This tenant has no subscription — bind a plan first.');
    }

    /**
     * An empty date field means "no bound", which for `ends_at` is perpetual —
     * so it has to stay null rather than collapsing to today.
     */
    private function date(?string $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value);
    }
}
