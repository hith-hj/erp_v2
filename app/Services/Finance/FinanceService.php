<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Actions\Finance\ArchiveAccount;
use App\Actions\Finance\ChangeCashier;
use App\Actions\Finance\SaveAccount;
use App\Actions\Finance\SaveCashier;
use App\Models\Operational\Account;
use App\Models\Operational\AccountType;
use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\TableQuery;
use Illuminate\Http\Request;

final class FinanceService
{
    public function index(User $actor, string $resource, array $filters): array
    {
        $class = $this->model($resource);
        $ability = $resource === 'cashiers' && ! \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('cashiers.view') ? 'cash-postings.view' : $resource.'.view';
        app(OperationalAccess::class)->authorize($actor, $ability);
        $query = $class::query()->with($resource === 'accounts' ? ['material', 'accountType'] : ['currency']);
        if ($resource === 'accounts') {
            if (! empty($filters['search'])) {
                $query->where(fn ($query) => $query->whereHas('material', fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
                    ->orWhereHas('accountType', fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%')));
            }
            $query->orderByDesc('id');
            $perPage = in_array((int) ($filters['per_page'] ?? 25), [15, 25, 50, 100], true) ? (int) ($filters['per_page'] ?? 25) : 25;
        } else {
            $perPage = TableQuery::apply($query, new Request($filters), ['name'], ['name', 'created_at']);
        }

        return ['resource' => $resource, 'records' => $query->paginate($perPage)->withQueryString()];
    }

    public function materialAccounts(User $actor, string $materialId): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        app(OperationalAccess::class)->authorize($actor, 'accounts.view');

        $accounts = Account::query()->where('material_id', $materialId)->with('accountType')->orderByDesc('id')
            ->paginate(15, ['*'], 'cost_page')->withQueryString();
        $totals = [];
        foreach (\App\Models\Operational\AccountingEntry::query()
            ->whereIn('account_id', $accounts->pluck('id'))
            ->orderBy('id')->lazyById(500) as $entry) {
            $amount = \Brick\Math\BigDecimal::of($entry->amount);
            if ($entry->kind === 'reversal') {
                $amount = $amount->negated();
            }
            $key = $entry->currency_id;
            $prior = $totals[$entry->account_id][$key]['amount'] ?? '0';
            $totals[$entry->account_id][$key] = ['code' => $entry->currency_code,
                'amount' => (string) \Brick\Math\BigDecimal::of($prior)->plus($amount)->toScale(8)];
        }
        foreach ($accounts as $account) {
            $account->setAttribute('currency_balances', $totals[$account->id] ?? []);
        }

        return $accounts;
    }

    public function cashier(User $actor, string $id, array $filters): array
    {
        $canViewBalance = \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('cashiers.view');
        app(OperationalAccess::class)->authorize($actor, $canViewBalance ? 'cashiers.view' : 'cash-postings.view');
        $cashier = Cashier::query()->with('currency')->findOrFail($id);
        $history = \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('cash-postings.view')
            ? app(CashService::class)->index($actor, array_replace($filters, ['cashier_id' => $id]))
            : ['postings' => null];

        return compact('cashier', 'canViewBalance') + $history;
    }

    public function form(User $actor, string $resource, ?string $id, array $filters): array
    {
        $class = $this->model($resource);
        app(OperationalAccess::class)->authorize($actor, $resource.'.'.($id === null ? 'create' : 'update'));
        $record = $id === null ? null : $class::query()->findOrFail($id);
        $materials = collect();
        $types = collect();
        $currencies = collect();
        $contextMaterial = null;
        if ($resource === 'accounts') {
            $contextMaterial = $record?->material ?? (empty($filters['material_id']) ? null : Material::query()->where('is_active', true)->findOrFail($filters['material_id']));
            $materials = $contextMaterial === null ? collect() : collect([$contextMaterial]);
            $types = AccountType::query()->when(! empty($filters['reference_search']), fn ($query) => $query->where('name', 'like', '%'.$filters['reference_search'].'%'))->orderBy('name')->limit(100)->get();
            if ($record !== null) {
                $materials = collect([$record->material]);
                $types = collect([$record->accountType]);
            }
        } else {
            $currencies = Currency::query()->when(! empty($filters['reference_search']), fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$filters['reference_search'].'%')->orWhere('code', 'like', '%'.$filters['reference_search'].'%')))->orderBy('name')->limit(100)->get();
            if ($record === null && empty($filters['reference_search'])) {
                $defaultCurrency = Currency::query()->where('default_slot', 1)->first();
                if ($defaultCurrency !== null && ! $currencies->contains('id', $defaultCurrency->id)) {
                    $currencies->push($defaultCurrency);
                }
            }
            if ($record !== null && ! $currencies->contains('id', $record->currency_id)) {
                $currencies->push($record->currency);
            }
        }

        return compact('resource', 'record', 'materials', 'types', 'currencies', 'contextMaterial');
    }

    public function save(User $actor, string $resource, array $data, ?string $id = null): Account|Cashier
    {
        $this->model($resource);

        return $resource === 'accounts' ? app(SaveAccount::class)->handle($actor, $data, $id) : app(SaveCashier::class)->handle($actor, $data, $id);
    }

    public function change(User $actor, string $resource, string $id, string $operation, int $version): ?string
    {
        $this->model($resource);
        if ($resource === 'accounts') {
            abort_unless($operation === 'delete', 404);
            app(OperationalAccess::class)->authorize($actor, 'accounts.delete');
            $materialId = Account::query()->findOrFail($id)->material_id;
            app(ArchiveAccount::class)->handle($actor, $id, $version);

            return $materialId;
        }
        app(ChangeCashier::class)->handle($actor, $id, $operation, $version);

        return null;
    }

    private function model(string $resource): string
    {
        return match ($resource) {
            'accounts' => Account::class,
            'cashiers' => Cashier::class,
            default => abort(404),
        };
    }
}
