<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Enums\PlanLimit;
use App\Http\Requests\Concerns\ResolvesPlanFormInput;
use App\Models\Central\Feature;
use App\Models\Central\Plan;
use App\Services\Plans\PlanFormInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The plan-template form, shared by create and edit (Spec §5, §28).
 *
 * Two invariants live here because both are properties of the *input*:
 *
 *  - **limits and features are declarations, not values.** A blank limit means
 *    *inherit*, so the key is left out of `limits_json` entirely, and a feature
 *    chosen as "inherit" is absent too. Writing a null or a false instead would
 *    turn "this template says nothing" into "this template says zero", which is
 *    a different entitlement.
 *  - **a template may not inherit from itself or from one of its own
 *    descendants.** That is the only way this form can create an inheritance
 *    cycle, and the alternative is the resolver guarding against one on every
 *    read.
 *
 * `limits.*` and `features.*` are validated as wildcards rather than one rule
 * per key: a feature key is dotted (`reporting.export`), and a rule named
 * `features.reporting.export` would be read as a *nested* input path, so it
 * would never see the value it was written for.
 */
abstract class PlanRequest extends FormRequest
{
    use ResolvesPlanFormInput;

    /**
     * The template being edited, or null when creating one.
     *
     * The difference between create and edit drives both the rules (a `slug` is
     * required on create, a `version` on edit) and the cycle check.
     */
    abstract protected function plan(): ?Plan;

    /**
     * The form input normaliser, resolved lazily so validation does not depend
     * on the container being booted.
     */
    protected function formInput(): PlanFormInput
    {
        return app(PlanFormInput::class);
    }

    /**
     * The limit keys the form must render a control for.
     *
     * @return array<int, PlanLimit>
     */
    final public static function limitKeys(): array
    {
        return PlanLimit::cases();
    }

    /**
     * A plan template is a row in a catalogue, not a tenant's entitlement, and
     * this form can bind no tenant to anything — authorisation is the
     * `auth:central` route middleware's job.
     */
    final public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    final public function rules(): array
    {
        $plan = $this->plan();

        return [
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
        ];
    }

    /**
     * The plan-template attributes to write, with the two blobs normalised.
     *
     * `slug` is deliberately absent on an edit: it is the stable handle the rest
     * of the system refers to, so it is never part of an update.
     *
     * @return array<string, mixed>
     */
    final public function planAttributes(): array
    {
        $plan = $this->plan();

        return [
            'name' => (string) $this->input('name'),
            ...($plan === null ? ['slug' => (string) $this->input('slug')] : []),
            'description' => $this->input('description'),
            'parent_id' => $this->input('parent_id'),
            'limits_json' => $this->limits(),
            'features_json' => $this->features($this->featureKeysFor()),
            'is_active' => $this->boolean('is_active'),
            'is_system_default' => $this->boolean('is_system_default'),
        ];
    }

    /**
     * Every feature key the form must render a control for.
     *
     * @return array<int, string>
     */
    final public function featureKeysFor(): array
    {
        $catalogue = Feature::query()->pluck('key')->all();

        // Keys already declared on the template are kept even when their
        // catalogue row has since been deleted: a grant outlives its
        // documentation, and a save must never silently drop one.
        return array_values(array_unique([
            ...$catalogue,
            ...array_keys($this->plan()?->features() ?? []),
        ]));
    }

    /**
     * A template may not inherit from itself or from one of its own
     * descendants.
     */
    final public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $plan = $this->plan();
            $parentId = $this->input('parent_id');

            if ($plan === null || ! is_string($parentId) || $parentId === '') {
                return;
            }

            $candidate = Plan::query()->find($parentId);

            if ($candidate === null) {
                return;
            }

            foreach (array_merge([$candidate], $candidate->inheritanceChain()) as $ancestor) {
                if ($ancestor->id === $plan->id) {
                    $validator->errors()->add(
                        'parent_id',
                        'A template cannot inherit from itself or from one of its own descendants.',
                    );

                    return;
                }
            }
        });
    }
}
