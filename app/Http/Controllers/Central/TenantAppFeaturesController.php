<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\AppChannel;
use App\Models\Central\Tenant;
use App\Services\Plans\PlanResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TenantAppFeaturesController
{
    public function __invoke(Request $request, Tenant $tenant, PlanResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'app_features' => ['required', 'array:'.implode(',', array_column(AppChannel::cases(), 'value'))],
            'app_features.*' => ['nullable', Rule::in(['0', '1'])],
        ]);

        DB::connection('central')->transaction(function () use ($tenant, $data): void {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $subscription = $locked->currentSubscription();
            abort_if($subscription === null, 409, __('Bind a subscription before configuring app access.'));
            $overrides = $subscription->feature_overrides_json ?? [];
            foreach ($data['app_features'] as $channel => $decision) {
                $key = AppChannel::from($channel)->feature();
                if ($decision === null) {
                    unset($overrides[$key]);
                } else {
                    $overrides[$key] = (string) $decision === '1';
                }
            }
            $subscription->update(['feature_overrides_json' => $overrides]);
        });
        $resolver->forget($tenant);

        return back()->with('status', __('App feature access updated.'));
    }
}
