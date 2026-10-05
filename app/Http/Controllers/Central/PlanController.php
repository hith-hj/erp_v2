<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\PlanLimit;
use App\Exceptions\StaleRecordException;
use App\Http\Controllers\Concerns\CollectsPlanFormInput;
use App\Http\Controllers\Controller;
use App\Models\Central\Feature;
use App\Models\Central\Plan;
use App\Services\Plans\TemplateForker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Central catalogue of plan *templates* (Spec §5, §28).
 *
 * Everything here writes through the model rather than through a manager,
 * because a template is a row in a catalogue and not a tenant's entitlement:
 * nothing on this screen can bind a tenant to anything. The two invariants it
 * exists to protect are
 *
 *  - **limits and features are declarations, not values.** A blank limit means
 *    *inherit*, so the key is left out of `limits_json` entirely, and a feature
 *    chosen as "inherit" is absent too. Writing a null or a false instead
 *    would turn "this template says nothing" into "this template says zero",
 *    which is a different entitlement.
 *  - **two admins editing the same template must not silently overwrite each
 *    other.** `update()` writes through
 *    {@see \App\Models\Concerns\HasVersion::saveWithVersion()} against the
 *    version the form was rendered with, and refuses rather than losing an
 *    edit.
 */
final class PlanController extends Controller
{
    use CollectsPlanFormInput;

    public function index(): View
    {
        return view('central.plans.index', [
            'plans' => Plan::query()->withCount('subscriptions')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('central.plans.create', $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        [$validated, $limits, $features] = $this->validatePlan($request);

        $plan = new Plan([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'limits_json' => $limits,
            'features_json' => $features,
            'is_active' => $request->boolean('is_active'),
            'is_system_default' => $request->boolean('is_system_default'),
        ]);

        $plan->save();

        return redirect()
            ->route('central.plans.edit', $plan)
            ->with('status', 'Plan "'.$plan->name.'" created.');
    }

    public function edit(string $plan): View
    {
        $plan = Plan::query()->findOrFail($plan);

        return view('central.plans.edit', $this->formData($plan));
    }

    public function update(Request $request, string $plan): RedirectResponse
    {
        $plan = Plan::query()->findOrFail($plan);

        [$validated, $limits, $features] = $this->validatePlan($request, $plan);

        $plan->fill([
            'name' => $validated['name'],
            // `slug` is deliberately absent: it is the stable handle the rest of
            // the system refers to, so it is never part of an edit.
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'limits_json' => $limits,
            'features_json' => $features,
            'is_active' => $request->boolean('is_active'),
            'is_system_default' => $request->boolean('is_system_default'),
        ]);

        try {
            $plan->saveWithVersion((int) $validated['version']);
        } catch (StaleRecordException $e) {
            // Nothing was written: the assertion happens before the save, so
            // the admin gets their own edit back with the conflict explained.
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('central.plans.edit', $plan)
            ->with('status', 'Plan "'.$plan->name.'" updated.');
    }

    /**
     * Deep-clone a template into a new one, carrying its declared limits,
     * features and parent — see {@see TemplateForker}.
     */
    public function fork(Request $request, string $plan): RedirectResponse
    {
        $source = Plan::query()->findOrFail($plan);

        // Prefixed field names so a failed fork cannot refill the edit form's
        // own `name` / `slug` inputs on the way back.
        $validated = $request->validate([
            'fork_name' => ['required', 'string', 'max:255'],
            'fork_slug' => [
                'required', 'string', 'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(Plan::class, 'slug'),
            ],
        ]);

        $fork = app(TemplateForker::class)->fork(
            $source,
            $validated['fork_name'],
            $validated['fork_slug'],
        );

        return redirect()
            ->route('central.plans.edit', $fork)
            ->with('status', 'Forked "'.$source->name.'" into "'.$fork->name.'".');
    }

    /**
     * Retire a template: it leaves the assign picker but keeps its
     * subscriptions and its history. Never a delete.
     */
    public function retire(string $plan): RedirectResponse
    {
        return $this->setActive($plan, false);
    }

    /**
     * Bring a retired template back into the picker.
     */
    public function restore(string $plan): RedirectResponse
    {
        return $this->setActive($plan, true);
    }

    private function setActive(string $plan, bool $active): RedirectResponse
    {
        $plan = Plan::query()->findOrFail($plan);

        $plan->is_active = $active;
        $plan->save();

        return redirect()->route('central.plans.index')->with('status', $active
            ? 'Plan "'.$plan->name.'" restored to the picker.'
            : 'Plan "'.$plan->name.'" retired. Existing subscriptions are unaffected.');
    }

    /**
     * Validate the form and normalise the two JSON blobs it writes.
     *
     * `limits.*` and `features.*` are validated as wildcards rather than one
     * rule per key: a feature key is dotted (`reporting.export`), and a rule
     * named `features.reporting.export` would be read as a *nested* input
     * path, so it would never see the value it was written for.
     *
     * @return array{0: array<string, mixed>, 1: array<string, int|float>, 2: array<string, array{enabled: bool}>}
     */
    private function validatePlan(Request $request, ?Plan $plan = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                $plan === null ? 'required' : 'sometimes',
                'string',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                // The model class, not the bare table name: these models live on
                // the `central` connection, and a bare `unique('plans', …)`
                // would query the *default* connection and fail with
                // "no such table".
                Rule::unique(Plan::class, 'slug')->ignore($plan?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'parent_id' => ['nullable', 'string', Rule::exists(Plan::class, 'id')],
            'version' => [$plan === null ? 'nullable' : 'required', 'integer'],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $featureKeys = $this->featureKeysFor($plan);

        $this->rejectCycle($plan, $validated['parent_id'] ?? null);

        return [
            $validated,
            $this->collectLimits($this->arrayInput($request, 'limits')),
            $this->collectFeatures($this->arrayInput($request, 'features'), $featureKeys),
        ];
    }

    /**
     * A template may not inherit from itself or from one of its own
     * descendants. That is the only way this screen can create an inheritance
     * cycle, and the alternative is the resolver guarding against one on every
     * read.
     */
    private function rejectCycle(?Plan $plan, ?string $parentId): void
    {
        if ($plan === null || $parentId === null) {
            return;
        }

        $candidate = Plan::query()->find($parentId);

        if ($candidate === null) {
            return;
        }

        foreach (array_merge([$candidate], $candidate->inheritanceChain()) as $ancestor) {
            if ($ancestor->id === $plan->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A template cannot inherit from itself or from one of its own descendants.',
                ]);
            }
        }
    }

    /**
     * Every feature key the form must render a control for.
     *
     * @return array<int, string>
     */
    private function featureKeysFor(?Plan $plan): array
    {
        $catalogue = Feature::query()->pluck('key')->all();

        // Keys already declared on the template are kept even when their
        // catalogue row has since been deleted: a grant outlives its
        // documentation, and a save must never silently drop one.
        return array_values(array_unique([
            ...$catalogue,
            ...array_keys($plan?->features() ?? []),
        ]));
    }

    /**
     * Everything the create/edit form needs.
     *
     * @return array<string, mixed>
     */
    private function formData(?Plan $plan = null): array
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
            'featureKeys' => $this->featureKeysFor($plan),
            'catalogue' => Feature::query()->orderBy('key')->get(),
            'parentOptions' => $parents->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
