<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Actions\Finance\PostCash;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class CashService
{
    public function index(User $actor, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.view');

        return $this->history($filters);
    }

    public function cashier(User $actor, string $id, array $filters): array
    {
        $allowed = app(OperationalAccess::class)->authorizeAnyView($actor, 'cashiers.view', 'cash-postings.view');
        $canViewBalance = in_array('cashiers.view', $allowed, true);
        $cashier = Cashier::query()->with('currency')->findOrFail($id);
        $history = in_array('cash-postings.view', $allowed, true)
            ? $this->history(array_replace($filters, ['cashier_id' => $id]))
            : ['postings' => null];

        return compact('cashier', 'canViewBalance') + $history;
    }

    public function form(User $actor, array $filters): array
    {
        $kind = $filters['kind'] ?? 'deposit';
        abort_unless(in_array($kind, ['deposit', 'withdrawal', 'transfer'], true), 404);
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.$kind);
        $cashiers = Cashier::query()->with('currency')->where('is_active', true)
            ->when(! empty($filters['search']), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->orderBy('name')->limit(100)->get();
        $selectedCashier = ! empty($filters['cashier_id'])
            ? Cashier::query()->with('currency')->where('is_active', true)->findOrFail($filters['cashier_id'])
            : (empty($filters['search']) ? Cashier::query()->with('currency')->where('is_active', true)->where('default_slot', 1)->first() : null);
        if ($selectedCashier !== null && ! $cashiers->contains('id', $selectedCashier->id)) {
            $cashiers->push($selectedCashier);
        }
        $selectedCashierId = $selectedCashier?->id;
        $contextCashier = empty($filters['cashier_id']) ? null : $selectedCashier;
        $destinations = $kind !== 'transfer' ? collect() : Cashier::query()->with('currency')->where('is_active', true)
            ->when(! empty($filters['destination_search']), fn ($query) => $query->where('name', 'like', '%'.$filters['destination_search'].'%'))
            ->orderBy('name')->limit(100)->get();

        return compact('kind', 'cashiers', 'destinations', 'selectedCashierId', 'contextCashier');
    }

    public function post(User $actor, array $data, ?string $reverseId = null): CashPosting
    {
        return app(PostCash::class)->handle($actor, $data, $reverseId);
    }

    private function history(array $filters): array
    {
        $query = CashPosting::query()->with(['cashier', 'destination', 'reversal', 'partnerEntry.partner']);
        if (! empty($filters['cashier_id'])) {
            $query->where(fn ($query) => $query->where('cashier_id', $filters['cashier_id'])->orWhere('destination_id', $filters['cashier_id']));
        }
        if (! empty($filters['search'])) {
            $query->where('reason', 'like', '%'.$filters['search'].'%');
        }
        $perPage = in_array((int) ($filters['per_page'] ?? 25), [15, 25, 50, 100], true) ? (int) ($filters['per_page'] ?? 25) : 25;

        return ['postings' => $query->orderByDesc('id')->paginate($perPage)->withQueryString()];
    }
}
