<?php

declare(strict_types=1);

namespace App\Services\Partners;

use App\Actions\Partners\PostPartnerCash;
use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerCashEntry;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeSettlement;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class PartnerFinanceService
{
    public function summaries(User $actor, array $ids): array
    {
        app(OperationalAccess::class)->authorize($actor, 'partners.view');
        app(OperationalAccess::class)->authorize($actor, 'partner-finance.view');

        return app(PartnerBalances::class)->current($ids);
    }

    public function show(User $actor, string $id, array $input): array
    {
        app(OperationalAccess::class)->authorize($actor, 'partners.view');
        app(OperationalAccess::class)->authorize($actor, 'partner-finance.view');
        Partner::query()->findOrFail($id);
        $filters = Validator::make($input, PartnerFinanceRules::filters())->validate();
        if (! empty($filters['currency_id'])) {
            app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Currency::class)->findOrFail($filters['currency_id']);
        }
        $documents = $payments = $returns = $credits = null;
        if (Gate::forUser($actor->fresh())->allows('documents.view')) {
            $documentKinds = app(\App\Services\Finance\TradeDocumentAccess::class)->kinds($actor);
            $credits = $this->filter(\App\Models\Operational\TradeCreditApplication::query()
                ->whereHas('bill.document', fn ($q) => $q->where('partner_id', $id)->whereIn('kind', $documentKinds)
                    ->when($filters['currency_id'] ?? null, fn ($q, $currency) => $q->where('currency_id', $currency))
                    ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('kind', $role === 'customer' ? 'sale' : 'purchase'))), $filters, 'created_at', null)
                ->with(['bill.document', 'sourceReturn.document'])->orderByDesc('id')
                ->paginate(25, ['*'], 'credits_page', $filters['credits_page'] ?? 1)->withQueryString();
            $documents = $this->filter(TradeDocument::query()->where('partner_id', $id)->whereIn('kind', $documentKinds), $filters, 'created_at')
                ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('kind', $role === 'customer' ? 'sale' : 'purchase'))
                ->with('bill')->orderByDesc('id')->paginate(25, ['*'], 'documents_page', $filters['documents_page'] ?? 1)->withQueryString();
            $documentIds = TradeDocument::query()->where('partner_id', $id)->whereIn('kind', $documentKinds)->select('id');
            $payments = $this->filter(TradeSettlement::query()->whereHas('bill.document', fn ($q) => $q->where('partner_id', $id)->whereIn('kind', $documentKinds))
                ->when($filters['role'] ?? null, fn ($q, $role) => $q->whereHas('bill.document', fn ($d) => $d->where('kind', $role === 'customer' ? 'sale' : 'purchase'))), $filters, 'created_at', 'bill_currency_id')
                ->with(['bill.document', 'cashPosting.cashier', 'reversal'])->orderByDesc('id')
                ->paginate(25, ['*'], 'payments_page', $filters['payments_page'] ?? 1)->withQueryString();
            $returns = $this->filter(TradeReturn::query()->whereIn('trade_document_id', $documentIds)
                ->whereHas('document', fn ($q) => $q->when($filters['currency_id'] ?? null, fn ($d, $currency) => $d->where('currency_id', $currency))
                    ->when($filters['role'] ?? null, fn ($d, $role) => $d->where('kind', $role === 'customer' ? 'sale' : 'purchase'))), $filters, 'created_at', null)
                ->with('document')->orderByDesc('id')->paginate(25, ['*'], 'returns_page', $filters['returns_page'] ?? 1)->withQueryString();
        }
        $cash = $this->filter(PartnerCashEntry::query()->where('partner_id', $id), $filters, 'created_at')
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->with(['cashPosting.cashier', 'reversal', 'original'])->orderByDesc('id')
            ->paginate(25, ['*'], 'cash_page', $filters['cash_page'] ?? 1)->withQueryString();

        return ['summary' => $this->summaries($actor, [$id])[$id] ?? [], 'documents' => $documents, 'payments' => $payments,
            'returns' => $returns, 'credits' => $credits, 'cash' => $cash, 'currencies' => app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Currency::class)->orderBy('name')->limit(100)->pluck('code', 'id')];
    }

    public function form(User $actor, array $input): array
    {
        $filters = Validator::make($input, ['kind' => ['nullable', 'in:receipt,payment'], 'partner_id' => ['nullable', 'ulid'],
            'cashier_id' => ['nullable', 'ulid'], 'search' => ['nullable', 'string', 'max:255']])->validate();
        $kind = $filters['kind'] ?? 'receipt';
        app(OperationalAccess::class)->authorize($actor, 'partner-finance.'.($kind === 'receipt' ? 'receive' : 'pay'));
        app(OperationalAccess::class)->authorize($actor, 'partners.view');
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.($kind === 'receipt' ? 'deposit' : 'withdrawal'));
        $partners = Partner::query()->where('is_active', true)->when($filters['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', '%'.$s.'%'))
            ->orderBy('name')->limit(100)->pluck('name', 'id');
        if (! empty($filters['partner_id'])) {
            $selected = Partner::query()->where('is_active', true)->findOrFail($filters['partner_id']);
            $partners->put($selected->id, $selected->name);
        }
        $cashiers = Cashier::query()->where('is_active', true)->with('currency')->orderBy('name')->limit(100)->get();
        if (! empty($filters['cashier_id']) && ! $cashiers->contains('id', $filters['cashier_id'])) {
            $cashiers->push(Cashier::query()->where('is_active', true)->with('currency')->findOrFail($filters['cashier_id']));
        }

        $partnerRoles = Partner::query()->whereKey($partners->keys())->with('types')->get()->mapWithKeys(fn ($partner) => [
            $partner->id => $partner->types->map(fn ($type) => mb_strtolower($type->code))
                ->filter(fn ($role) => in_array($role, ['customer', 'vendor'], true))->unique()->values()->all(),
        ]);

        $currencyOptions = Currency::query()->orderBy('name')->limit(100)->get(['id', 'code', 'rate_to_default']);
        $currencyRates = $currencyOptions->merge($cashiers->pluck('currency')->filter())->keyBy('id')
            ->map(fn ($currency) => ['code' => $currency->code, 'rate' => $currency->rate_to_default]);

        return compact('kind', 'partners', 'cashiers', 'partnerRoles', 'currencyRates') + ['currencies' => $currencyOptions->pluck('code', 'id')];
    }

    public function post(User $actor, array $input, ?string $reverseId = null): PartnerCashEntry
    {
        return app(PostPartnerCash::class)->handle($actor, $input, $reverseId);
    }

    private function filter(Builder $query, array $filters, string $date, ?string $currency = 'currency_id'): Builder
    {
        return $query->when($filters['from'] ?? null, fn ($q, $from) => $q->where($date, '>=', \App\Support\WorkspaceTime::start($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where($date, '<=', \App\Support\WorkspaceTime::end($to)))
            ->when($currency !== null && ! empty($filters['currency_id']), fn ($q) => $q->where($currency, $filters['currency_id']));
    }
}
