<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Actions\Accounting\PostAccountingEntry;
use App\Actions\Accounting\SaveBudgetReport;
use App\Actions\Accounting\SaveCapital;
use App\Models\Operational\AccountingEntry;
use App\Models\Operational\BudgetReport;
use App\Models\Operational\Capital;
use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\WorkspaceTime;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AccountingService
{
    public function post(User $actor, array $data, ?string $reverseId = null): AccountingEntry
    {
        return app(PostAccountingEntry::class)->handle($actor, $data, $reverseId);
    }

    public function capital(User $actor, array $data): Capital
    {
        return app(SaveCapital::class)->handle($actor, $data);
    }

    public function saveBudget(User $actor, array $data): BudgetReport
    {
        return app(SaveBudgetReport::class)->handle($actor, $data);
    }

    public function deleteBudget(User $actor, string $id, int $version): void
    {
        app(SaveBudgetReport::class)->delete($actor, $id, $version);
    }

    public function index(User $actor, array $input): array
    {
        app(OperationalAccess::class)->authorize($actor, 'accounting.view');
        $filters = Validator::make($input, AccountingRules::filters())->validate();
        $entries = $this->entries($filters)->with(['expense', 'capital', 'material', 'reversal', 'original', 'cashPosting.cashier'])
            ->orderByDesc('id')->paginate(25)->withQueryString();
        $summary = [];
        // One paged list and one exact, bounded-memory stream; no per-row queries.
        foreach ($this->entries($filters)->leftJoin('accounting_entries as original', 'original.id', '=', 'accounting_entries.reverses_id')
            ->select('accounting_entries.*', 'original.kind as original_kind')->orderBy('accounting_entries.id')->cursor() as $entry) {
            $kind = $entry->kind === 'reversal' ? $entry->original_kind : $entry->kind;
            $amount = BigDecimal::of($entry->amount);
            if ($entry->kind === 'reversal') {
                $amount = $amount->negated();
            }
            $key = $entry->currency_code;
            $summary[$key][$kind] = (string) BigDecimal::of($summary[$key][$kind] ?? '0')->plus($amount)->toScale(8);
            if (in_array($kind, ['expense-payment', 'expense-receipt'], true)) {
                $summary[$key]['net-expense'] = (string) BigDecimal::of($summary[$key]['net-expense'] ?? '0')
                    ->plus($kind === 'expense-payment' ? $amount : $amount->negated())->toScale(8);
            }
        }

        $capitalBalances = [];
        $capitalContributors = [];
        foreach (AccountingEntry::query()->leftJoin('accounting_entries as original', 'original.id', '=', 'accounting_entries.reverses_id')
            ->whereNotNull('accounting_entries.capital_id')->select('accounting_entries.*', 'original.kind as original_kind')
            ->orderBy('accounting_entries.id')->cursor() as $entry) {
            $kind = $entry->kind === 'reversal' ? $entry->original_kind : $entry->kind;
            $amount = BigDecimal::of($entry->amount);
            if (($kind === 'capital-withdrawal') !== ($entry->kind === 'reversal')) {
                $amount = $amount->negated();
            }
            $key = $entry->currency_code;
            $capitalBalances[$key] = (string) BigDecimal::of($capitalBalances[$key] ?? '0')->plus($amount)->toScale(8);
            $name = $entry->contributor_name ?? __('Unassigned contributor');
            $capitalContributors[$name][$key] = (string) BigDecimal::of($capitalContributors[$name][$key] ?? '0')->plus($amount)->toScale(8);
        }

        return ['entries' => $entries, 'summary' => $summary, 'capitalBalances' => $capitalBalances, 'capitalContributors' => $capitalContributors,
            'capitalCashiers' => Cashier::query()->where('is_active', true)->with('currency')->orderBy('name')->limit(100)->get(), 'capital' => Capital::query()->where('slot', 1)->first(),
            'expenses' => Expense::query()->orderBy('name')->limit(100)->pluck('name', 'id')];
    }

    public function form(User $actor, string $kind, array $filters): array
    {
        abort_unless(isset(AccountingRules::KINDS[$kind]), 404);
        app(OperationalAccess::class)->authorize($actor, 'accounting.'.AccountingRules::KINDS[$kind]);
        if ($kind === 'allocation') {
            app(OperationalAccess::class)->authorize($actor, 'materials.view');
        } else {
            app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.(in_array($kind, ['capital-contribution', 'expense-receipt'], true) ? 'deposit' : 'withdrawal'));
        }
        $filters = Validator::make($filters, AccountingRules::filters())->validate();
        $search = $filters['search'] ?? null;
        $expenses = str_starts_with($kind, 'capital-') ? collect() : Expense::query()
            ->when($search, fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->limit(100)->pluck('name', 'id');
        $materials = $kind !== 'allocation' ? collect() : Material::query()->where('is_active', true)
            ->when($search, fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->limit(100)->pluck('name', 'id');
        if ($kind === 'allocation' && ! empty($filters['material_id'])) {
            $selected = Material::query()->where('is_active', true)->findOrFail($filters['material_id']);
            $materials->put($selected->id, $selected->name);
        }
        $cashiers = $kind === 'allocation' ? collect() : Cashier::query()->where('is_active', true)->with('currency')
            ->when($search, fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->limit(100)->get();

        return compact('kind', 'expenses', 'materials', 'cashiers') + ['currencies' => Currency::query()->orderBy('name')->limit(100)->get(),
            'capital' => Capital::query()->where('slot', 1)->first()];
    }

    public function ledger(User $actor, array $input): array
    {
        app(OperationalAccess::class)->authorize($actor, 'ledgers.view');
        $filters = Validator::make($input, AccountingRules::filters())->validate();
        [$from, $to] = $this->ledgerDates($filters);
        $start = WorkspaceTime::start($from);
        $end = WorkspaceTime::end($to);
        $cashierId = $filters['cashier_id'] ?? null;
        if ($cashierId !== null) {
            Cashier::query()->findOrFail($cashierId);
        }
        $ledger = app(CashLedger::class);
        $query = $ledger->query($cashierId)->whereBetween('cash_postings.created_at', [$start, $end]);
        $entries = $query->with(['cashier', 'destination', 'partnerEntry.partner'])->orderByDesc('cash_postings.id')->paginate(25)->withQueryString();
        $entries->getCollection()->each(fn ($entry) => $entry->setAttribute('ledger_delta', (string) $ledger->delta($entry, $cashierId)));
        $opening = $ledger->balances($end, $cashierId, $start);
        $closing = $ledger->balances($end, $cashierId);
        $from .= ' 00:00:00';
        $to .= ' 23:59:59';

        return compact('entries', 'opening', 'closing', 'cashierId', 'from', 'to') + [
            'cashiers' => Cashier::query()->orderBy('name')->limit(100)->pluck('name', 'id'),
            'currencies' => Currency::withTrashed()->pluck('code', 'id')->all(),
        ];
    }

    public function budgets(User $actor): array
    {
        app(OperationalAccess::class)->authorize($actor, 'budgets.view');

        return ['reports' => BudgetReport::query()->orderByDesc('id')->paginate(25)->withQueryString()];
    }

    public function budgetForm(User $actor): array
    {
        app(OperationalAccess::class)->authorize($actor, 'budgets.create');
        if (Currency::onlyTrashed()->exists()) {
            \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->authorize('access-archived-data');
        }
        abort_if(Currency::withTrashed()->count() > 1000, 422, __('Too many currencies for a position report.'));

        return ['currencies' => Currency::withTrashed()->orderBy('name')->get()];
    }

    public function budget(User $actor, string $id): BudgetReport
    {
        app(OperationalAccess::class)->authorize($actor, 'budgets.view');

        return BudgetReport::query()->findOrFail($id);
    }

    public function export(User $actor, string $resource, array $input, ?string $id = null): StreamedResponse
    {
        abort_unless(in_array($resource, ['accounting', 'ledgers', 'budgets'], true), 404);
        app(OperationalAccess::class)->authorize($actor, $resource.'.export');
        $filters = Validator::make($input, AccountingRules::filters())->validate();
        $report = $resource === 'budgets' ? BudgetReport::query()->findOrFail($id) : null;
        $cashierId = $filters['cashier_id'] ?? null;
        [$from, $to] = $this->ledgerDates($filters);
        $query = $resource === 'accounting' ? $this->entries($filters) : app(CashLedger::class)->query($cashierId)
            ->whereBetween('cash_postings.created_at', [WorkspaceTime::start($from), WorkspaceTime::end($to)]);

        return response()->streamDownload(function () use ($resource, $report, $query, $cashierId): void {
            $stream = fopen('php://output', 'wb');
            $write = function (array $values) use ($stream): void {
                $safe = array_map(fn ($v) => preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $v) ? "'".$v : $v, $values);
                fputcsv($stream, $safe, ',', '"', '');
            };
            if ($report !== null) {
                $write(['Section', 'Currency', 'Original amount', 'Rate', 'Reporting amount', 'Cutoff']);
                foreach ($report->report['breakdown'] as $row) {
                    $write([$row['section'], $row['currency'], $row['amount'], $row['rate'], $row['converted'], $report->cutoff]);
                }
                foreach (['assets', 'liabilities', 'net_assets', 'residual'] as $key) {
                    $write([$key, $report->report['currency'], '', '', $report->report[$key], $report->cutoff]);
                }
                $write(['Inventory valuation method', $report->inputs['valuation_method'] ?? 'manual']);
                $write(['Inventory valuation note', $report->inputs['valuation_note'] ?? '']);
                if (isset($report->report['profit_loss'])) {
                    $profitLoss = $report->report['profit_loss'];
                    $write(['Profit and loss', $profitLoss['start'], $profitLoss['end'], $profitLoss['basis']]);
                    if (isset($profitLoss['opening_inventory_valuation'])) {
                        $opening = $profitLoss['opening_inventory_valuation'];
                        $write(['Opening inventory valuation', $opening['method'], $opening['cutoff'], $opening['total']]);
                        if (! empty($opening['materials'])) {
                            $write(['Opening inventory material', 'Base unit', 'Quantity', 'Unit price', 'Value', 'Latest purchase line']);
                            foreach ($opening['materials'] as $material) {
                                $write([$material['name'], $material['unit_code'], $material['quantity'], $material['unit_price'], $material['value'], $material['latest_line_id']]);
                            }
                        }
                    }
                    $write(['Cost of goods sold basis', 'Opening inventory + net purchases - closing inventory']);
                    $write(['Expense basis', 'Recorded payments less recoveries; allocations, capital and settlement payments excluded. Unrecorded accruals and other income or costs excluded.']);
                    if (BigDecimal::of($profitLoss['sections']['cost_of_goods_sold'])->isNegative()) {
                        $write(['Review required', 'Closing inventory exceeds opening inventory plus net purchases. Review inventory values and non-purchase stock movements.']);
                    }
                    $write(['Component', 'Currency', 'Amount']);
                    foreach (AccountingRules::PROFIT_LOSS as $key => $label) {
                        $write([$label, $report->report['currency'], $profitLoss['sections'][$key]]);
                    }
                    $write(['Component', 'Currency', 'Original amount', 'Rate', 'Reporting amount']);
                    foreach ($profitLoss['breakdown'] as $row) {
                        $write([AccountingRules::PROFIT_LOSS[$row['section']], $row['currency'], $row['amount'], $row['rate'], $row['converted']]);
                    }
                }
                if (! empty($report->report['inventory_valuation']['materials'])) {
                    $write(['Material', 'Base unit', 'Quantity', 'Unit price', 'Inventory value', 'Purchase lines', 'Latest purchase line']);
                    foreach ($report->report['inventory_valuation']['materials'] as $material) {
                        $write([$material['name'], $material['unit_code'], $material['quantity'], $material['unit_price'],
                            $material['value'], $material['purchase_count'], $material['latest_line_id']]);
                    }
                }
            } else {
                $write(['ID', 'Date', 'Kind', 'Currency', 'Amount', 'Cash delta', 'Reason', 'Reverses']);
                foreach ($query->orderBy($resource === 'accounting' ? 'id' : 'cash_postings.id')->cursor() as $row) {
                    $write([$row->id, $row->created_at, $row->kind, $row->currency_code, $row->amount,
                        $resource === 'ledgers' ? (string) app(CashLedger::class)->delta($row, $cashierId) : '', $row->reason, $row->reverses_id]);
                }
            }
            fclose($stream);
        }, $resource.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function ledgerDates(array $filters): array
    {
        $day = $filters['from'] ?? $filters['to'] ?? WorkspaceTime::now()->toDateString();

        return [$filters['from'] ?? $day, $filters['to'] ?? $day];
    }

    private function entries(array $filters): Builder
    {
        return AccountingEntry::query()
            ->when($filters['material_id'] ?? null, fn ($q, $id) => $q->where('accounting_entries.material_id', $id))
            ->when($filters['expense_id'] ?? null, fn ($q, $id) => $q->where('accounting_entries.expense_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('accounting_entries.created_at', '>=', WorkspaceTime::start($date)))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('accounting_entries.created_at', '<=', WorkspaceTime::end($date)))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('accounting_entries.reason', 'like', '%'.$search.'%'));
    }
}
