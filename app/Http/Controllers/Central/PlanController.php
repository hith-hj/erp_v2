<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Plans\CreatePlanTemplate;
use App\Actions\Plans\SetPlanTemplateAvailability;
use App\Actions\Plans\UpdatePlanTemplate;
use App\Exceptions\PlanException;
use App\Exceptions\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\ForkPlanRequest;
use App\Http\Requests\Central\StorePlanRequest;
use App\Http\Requests\Central\UpdatePlanRequest;
use App\Models\Central\Plan;
use App\Services\Plans\PlanPresenter;
use App\Services\Plans\TemplateForker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Central catalogue of plan *templates* (Spec §5, §28).
 *
 * A thin HTTP shell: a form request decides whether the input is acceptable, an
 * action performs the write, a presenter builds the read model. All that is
 * left here is what is genuinely about the *response* — where to redirect, and
 * how a refusal is worded.
 *
 * The two invariants this screen exists to protect live below the controller,
 * because both are properties of the domain rather than of the form:
 *
 *  - **limits and features are declarations, not values.** A blank limit means
 *    *inherit*, so the key is left out of `limits_json` entirely.
 *  - **two admins editing the same template must not silently overwrite each
 *    other.** The update writes through
 *    {@see \App\Models\Concerns\HasVersion::saveWithVersion()} and refuses rather
 *    than losing an edit.
 */
final class PlanController extends Controller
{
    public function __construct(
        private PlanPresenter $presenter,
    ) {}

    public function index(\App\Services\Plans\PlanResolver $resolver): View
    {
        $query = Plan::query()->with('parent')->withCount('subscriptions');
        $perPage = \App\Support\TableQuery::apply($query, request(), ['name', 'slug'], ['name', 'slug', 'created_at']);

        $plans = $query->paginate($perPage)->withQueryString();

        return view('central.plans.index', [
            'plans' => $plans,
            'templateLimits' => $plans->getCollection()->mapWithKeys(
                fn (Plan $plan): array => [$plan->id => $resolver->templateLimits($plan)],
            ),
        ]);
    }

    public function create(): View
    {
        return view('central.plans.create', $this->presenter->formData());
    }

    public function edit(Plan $plan): View
    {
        return view('central.plans.edit', $this->presenter->formData($plan));
    }

    public function store(StorePlanRequest $request, CreatePlanTemplate $create): RedirectResponse
    {
        $plan = $create->handle($request->planAttributes());

        return redirect()
            ->route('central.plans.edit', $plan)
            ->with('status', __('Plan ":name" created.', ['name' => $plan->name]));
    }

    public function update(UpdatePlanRequest $request, Plan $plan, UpdatePlanTemplate $update): RedirectResponse
    {
        try {
            $update->handle($plan, $request->planAttributes(), $request->version());
        } catch (StaleRecordException $e) {
            // Nothing was written: the assertion happens before the save, so
            // the admin gets their own edit back with the conflict explained.
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('central.plans.edit', $plan)
            ->with('status', __('Plan ":name" updated.', ['name' => $plan->name]));
    }

    /**
     * Deep-clone a template into a new one, carrying its declared limits,
     * features and parent.
     */
    public function fork(ForkPlanRequest $request, Plan $plan, TemplateForker $forker): RedirectResponse
    {
        try {
            $fork = $forker->fork($plan, $request->name(), $request->slug());
        } catch (PlanException $e) {
            // A duplicate slug is the operator's own input, so it comes back as
            // a field error rather than a 500.
            throw ValidationException::withMessages(['fork_slug' => $e->getMessage()]);
        }

        return redirect()
            ->route('central.plans.edit', $fork)
            ->with('status', __('Forked ":name" into ":fork".', ['name' => $plan->name, 'fork' => $fork->name]));
    }

    /**
     * Retire a template: it leaves the assign picker but keeps its
     * subscriptions and its history. Never a delete.
     */
    public function retire(Plan $plan, SetPlanTemplateAvailability $availability): RedirectResponse
    {
        $availability->handle($plan, available: false);

        return redirect()
            ->route('central.plans.index')
            ->with('status', __('Plan ":name" retired. Existing subscriptions are unaffected.', ['name' => $plan->name]));
    }

    /**
     * Bring a retired template back into the picker.
     */
    public function restore(Plan $plan, SetPlanTemplateAvailability $availability): RedirectResponse
    {
        $availability->handle($plan, available: true);

        return redirect()
            ->route('central.plans.index')
            ->with('status', __('Plan ":name" restored to the picker.', ['name' => $plan->name]));
    }
}
