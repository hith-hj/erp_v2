<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\PlanLimit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\ExtendSubscriptionFeatureRequest;
use App\Http\Requests\Central\ExtendSubscriptionLimitRequest;
use App\Http\Requests\Central\ExtendSubscriptionTimeRequest;
use App\Http\Requests\Central\SubscriptionRequest;
use App\Models\Central\Feature;
use App\Models\Central\Tenant;
use App\Services\Plans\PlanPresenter;
use App\Services\Plans\PlanResolver;
use App\Services\Plans\SubscriptionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Central management of one tenant's subscription (Spec §35).
 *
 * Every write here goes through {@see SubscriptionManager}, the sole writer of
 * subscription state — which is what keeps "a tenant is bound to at most one
 * plan" true no matter which screen did the binding. This controller never
 * creates or updates a `TenantSubscription` itself.
 *
 * Two kinds of change are deliberately separate operations rather than one form
 * with a mode switch:
 *
 *  - `store()` **re-binds** the tenant: it supersedes the current row with a
 *    new plan, term and overrides. The old row is kept as history.
 *  - `extend*()` records an extension **on top of** the binding, without moving
 *    it — how a few extra days or a one-off feature are sold without implying
 *    the customer changed plans.
 */
final class SubscriptionController extends Controller
{
    public function __construct(
        private SubscriptionManager $manager,
        private PlanResolver $resolver,
        private PlanPresenter $presenter,
    ) {}

    public function show(Tenant $tenant): View
    {
        $subscription = $tenant->currentSubscription();

        return view('central.subscriptions.show', [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'plan' => $subscription?->plan,
            // Resolved, never read off the template: this screen exists to show
            // the difference between what a plan says and what this tenant gets.
            'effective' => $this->resolver->resolve($tenant),
            'limitRows' => $this->presenter->limitRows($tenant, $subscription, $subscription?->plan),
            'planOptions' => $this->presenter->planOptions(),
            'limitKeys' => PlanLimit::cases(),
            'featureKeys' => Feature::query()->orderBy('key')->pluck('key')->all(),
            'extensions' => $subscription?->extensions()->orderByDesc('starts_at')->get() ?? collect(),
            'history' => $tenant->subscriptions()->orderByDesc('starts_at')->get(),
        ]);
    }

    /**
     * Bind (or re-bind) the tenant to a plan with its own term and overrides.
     */
    public function store(SubscriptionRequest $request, Tenant $tenant): RedirectResponse
    {
        $plan = $request->plan();

        $this->manager->assign(
            $tenant,
            $plan,
            startsAt: $request->startsAt(),
            endsAt: $request->endsAt(),
            overrides: $request->limitOverrides(),
            featureOverrides: $request->featureOverrides(),
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', __('Tenant ":tenant" is now bound to ":plan".', ['tenant' => $tenant->name, 'plan' => $plan->name]));
    }

    /**
     * Add days to the paid term without touching the binding.
     */
    public function extendTime(ExtendSubscriptionTimeRequest $request, Tenant $tenant): RedirectResponse
    {
        $current = $tenant->currentSubscription();

        if ($current === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->extendTime(
            $tenant,
            $request->extraDays(),
            $request->newEndsAt($current->effectiveEnd()),
            $request->reason(),
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', __('Term extended by :days day(s).', ['days' => $request->extraDays()]));
    }

    /**
     * Grant one catalogue feature on top of the binding, without rebinding the
     * tenant to a plan that carries it.
     */
    public function extendFeature(ExtendSubscriptionFeatureRequest $request, Tenant $tenant): RedirectResponse
    {
        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->extendFeature(
            $tenant,
            $request->featureKey(),
            $request->endsAt(),
            $request->reason(),
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', __('Feature ":key" granted on top of the plan.', ['key' => $request->featureKey()]));
    }

    /**
     * Raise one limit without renegotiating it outright.
     */
    public function extendLimit(ExtendSubscriptionLimitRequest $request, Tenant $tenant): RedirectResponse
    {
        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->extendLimit(
            $tenant,
            $request->limitKey(),
            $request->delta(),
            $request->endsAt(),
            $request->reason(),
        );

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', __('Limit ":key" raised by :delta.', ['key' => $request->limitKey(), 'delta' => $request->delta()]));
    }

    /**
     * End the subscription now. The row is kept — it is the billing history —
     * and the tenant keeps reading whatever it already had.
     */
    public function cancel(Tenant $tenant): RedirectResponse
    {
        if ($tenant->currentSubscription() === null) {
            return $this->nothingToChange($tenant);
        }

        $this->manager->cancel($tenant);

        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('status', __('Subscription cancelled. The tenant is now read-only.'));
    }

    /**
     * Changing a tenant that has no subscription is a mistake, not a crash: the
     * manager would refuse, and a refusal has to read as an explanation rather
     * than a 500.
     */
    private function nothingToChange(Tenant $tenant): RedirectResponse
    {
        return redirect()
            ->route('central.subscriptions.show', $tenant)
            ->with('error', 'This tenant has no subscription — bind a plan first.');
    }
}
