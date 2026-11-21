<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Models\Operational\Partner;
use App\Models\Primary\User;
use App\Services\Tenancy\CustomerAppAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CustomerAppAccountController
{
    public function show(Request $request, string $user, CustomerAppAccess $access): View
    {
        $managedUser = User::query()->findOrFail($user);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $selected = $access->partnerId($managedUser, operationalDatabase()?->id);
        $partners = $this->customers()->when($data['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->limit(100)->pluck('name', 'id');
        if ($selected !== null && ! $partners->has($selected)) {
            $name = $this->customers()->whereKey($selected)->value('name');
            if ($name !== null) {
                $partners->put($selected, $name);
            }
        }

        return view('tenant.users.customer-app', compact('managedUser', 'partners', 'selected'));
    }

    public function update(Request $request, string $user): RedirectResponse
    {
        $managedUser = User::query()->findOrFail($user);
        $data = $request->validate(['partner_id' => ['present', 'nullable', 'ulid']]);
        $database = operationalDatabase();
        $key = ['user_id' => $managedUser->id, 'database_id' => $database->id];
        $accounts = DB::connection('primary')->table('customer_app_accounts');
        if ($data['partner_id'] === null) {
            $accounts->where($key)->delete();
        } else {
            if (! $managedUser->canAccessDatabase($database) || ! $this->customers()->whereKey($data['partner_id'])->exists()) {
                throw ValidationException::withMessages(['partner_id' => __('Choose an active customer and grant this user access to the operational database.')]);
            }
            $accounts->upsert([$key + ['partner_id' => $data['partner_id']]], ['user_id', 'database_id'], ['partner_id']);
        }

        return redirect()->route('tenant.users.show', $user)->with('status', __('Customers app access updated.'));
    }

    private function customers(): Builder
    {
        return Partner::query()->where('is_active', true)->whereHas('types', fn ($query) => $query->whereRaw('LOWER(code) = ?', ['customer']));
    }
}
