<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\AccountingEntry;
use App\Models\Operational\Partner;
use App\Models\Primary\User;
use App\Services\Partners\PartnerBalances;
use App\Services\Tenancy\OperationalAccess;
use App\Support\WorkspaceTime;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class BalanceReports
{
    public static function rules(): array
    {
        return ['kind' => ['nullable', Rule::in(['customer', 'vendor', 'capital'])],
            'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.WorkspaceTime::now()->toDateString()],
            'search' => ['nullable', 'string', 'max:100'], 'currency_id' => ['nullable', 'ulid'],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])]];
    }

    public function build(User $actor, array $input, bool $export = false): array
    {
        $filters = Validator::make($input, self::rules())->validate();
        $access = app(OperationalAccess::class);
        $partnerAbilities = ['partners.view', 'partner-finance.view'];
        $requested = match ($filters['kind'] ?? null) {
            'capital' => ['accounting.view'],
            'customer', 'vendor' => $partnerAbilities,
            default => [...$partnerAbilities, 'accounting.view'],
        };
        $allowed = $access->authorizeAnyView($actor, ...$requested);
        $canViewPartners = array_diff($partnerAbilities, $allowed) === [];
        $kind = $filters['kind'] ??= $canViewPartners ? 'customer' : 'capital';

        abort_unless($kind === 'capital' ? in_array('accounting.view', $allowed, true) : $canViewPartners, 403);

        if ($export) {
            $access->authorize($actor, $kind === 'capital' ? 'accounting.export' : 'partners.export');
        }

        return DB::connection('operational')->transaction(fn () => $this->calculate($actor, $filters));
    }

    private function calculate(User $actor, array $filters): array
    {
        $kind = $filters['kind'] ?? 'customer';
        $cutoff = $filters['cutoff'] ?? WorkspaceTime::now()->toDateString();
        $end = WorkspaceTime::end($cutoff);
        $rows = [];
        $partners = null;
        if ($kind === 'capital') {
            foreach (AccountingEntry::query()->leftJoin('accounting_entries as o', 'o.id', '=', 'accounting_entries.reverses_id')
                ->whereNotNull('accounting_entries.capital_id')->where('accounting_entries.created_at', '<=', $end)
                ->select('accounting_entries.*', 'o.kind as original_kind')->orderBy('accounting_entries.id')->cursor() as $entry) {
                $name = $entry->contributor_name ?? __('Unassigned contributor');
                if (! empty($filters['search']) && ! str_contains(mb_strtolower($name), mb_strtolower($filters['search']))) {
                    continue;
                }
                $amount = BigDecimal::of($entry->amount);
                $originalKind = $entry->kind === 'reversal' ? $entry->original_kind : $entry->kind;
                if (($originalKind === 'capital-withdrawal') !== ($entry->kind === 'reversal')) {
                    $amount = $amount->negated();
                }
                $key = $name.'|'.$entry->currency_id;
                $rows[$key] ??= ['name' => $name, 'currency_id' => $entry->currency_id, 'currency' => $entry->currency_code, 'owed_to_us' => '0', 'we_owe' => '0', 'balance' => '0'];
                $rows[$key]['balance'] = (string) BigDecimal::of($rows[$key]['balance'])->plus($amount)->toScale(8);
            }
        } else {
            $query = app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Partner::class)
                ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->orderBy('id');
            $partners = $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
            $names = $partners->pluck('name', 'id');
            $totals = [];
            $add = function ($row, string $field, string $amount) use (&$totals): void {
                $key = $row->partner_id.'|'.$row->currency_id;
                $totals[$key] ??= ['partner_id' => $row->partner_id, 'currency_id' => $row->currency_id, 'currency' => $row->currency_code, 'outstanding' => '0', 'credit' => '0', 'advance' => '0', 'direct_received' => '0', 'direct_paid' => '0'];
                $totals[$key][$field] = (string) BigDecimal::of($totals[$key][$field])->plus($amount)->toScale(8);
            };
            $db = DB::connection('operational');
            $documentKind = $kind === 'customer' ? 'sale' : 'purchase';
            $source = fn ($table) => $db->table($table)->join('trade_documents as d', 'd.id', '=', explode(' ', $table)[2].'.trade_document_id')
                ->whereIn('d.partner_id', $names->keys())->where('d.kind', $documentKind);
            $columns = ['d.partner_id', 'd.currency_id', 'd.currency_code'];
            foreach ($source('trade_bills as b')->where('b.created_at', '<=', $end)->select(...$columns)->addSelect('b.amount')->orderBy('b.id')->cursor() as $row) {
                $add($row, 'outstanding', $row->amount);
            }
            foreach ($source('trade_returns as r')->where('r.created_at', '<=', $end)->select(...$columns)->addSelect('r.amount', 'r.credit_amount')->orderBy('r.id')->cursor() as $row) {
                $add($row, 'outstanding', (string) BigDecimal::of($row->amount)->minus($row->credit_amount)->negated());
                $add($row, 'credit', $row->credit_amount);
            }
            foreach ($db->table('trade_settlements as s')->join('trade_bills as b', 'b.id', '=', 's.trade_bill_id')->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')
                ->leftJoin('trade_settlement_reversals as r', fn ($join) => $join->on('r.trade_settlement_id', '=', 's.id')->where('r.created_at', '<=', $end))
                ->whereIn('d.partner_id', $names->keys())->where('d.kind', $documentKind)->where('s.created_at', '<=', $end)->whereNull('r.id')
                ->select(...$columns)->addSelect('s.kind', 's.bill_amount')->orderBy('s.id')->cursor() as $row) {
                $add($row, $row->kind === 'payment' ? 'outstanding' : 'credit', (string) BigDecimal::of($row->bill_amount)->negated());
            }
            foreach ($db->table('trade_credit_applications as a')->join('trade_bills as b', 'b.id', '=', 'a.trade_bill_id')->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')
                ->whereIn('d.partner_id', $names->keys())->where('d.kind', $documentKind)->where('a.created_at', '<=', $end)
                ->select(...$columns)->addSelect('a.amount')->orderBy('a.id')->cursor() as $row) {
                $amount = (string) BigDecimal::of($row->amount)->negated();
                $add($row, 'outstanding', $amount);
                $add($row, 'credit', $amount);
            }
            foreach (app(PartnerBalances::class)->unallocated($names->keys()->all(), $end) as $advance) {
                if ($advance['role'] === $kind) {
                    $add((object) $advance, 'advance', $advance['net']);
                    $add((object) $advance, 'direct_received', $advance['received']);
                    $add((object) $advance, 'direct_paid', $advance['paid']);
                }
            }
            foreach ($totals as $key => $total) {
                $advance = BigDecimal::of($total['advance']);
                $owed = BigDecimal::of($total[$kind === 'customer' ? 'outstanding' : 'credit'])->plus($advance->isNegative() ? $advance->negated() : '0');
                $owe = BigDecimal::of($total[$kind === 'vendor' ? 'outstanding' : 'credit'])->plus($advance->isPositive() ? $advance : '0');
                $rows[$key] = ['name' => $names[$total['partner_id']], 'currency_id' => $total['currency_id'], 'currency' => $total['currency'],
                    'direct_received' => (string) BigDecimal::of($total['direct_received'])->toScale(8), 'direct_paid' => (string) BigDecimal::of($total['direct_paid'])->toScale(8),
                    'owed_to_us' => (string) $owed->toScale(8), 'we_owe' => (string) $owe->toScale(8), 'balance' => (string) $owed->minus($owe)->toScale(8)];
            }
        }
        if (! empty($filters['currency_id'])) {
            $rows = array_filter($rows, fn ($row) => $row['currency_id'] === $filters['currency_id']);
        }

        return compact('rows', 'partners', 'kind', 'cutoff') + ['currencies' => \App\Models\Operational\Currency::query()->orderBy('code')->pluck('code', 'id')];
    }
}
