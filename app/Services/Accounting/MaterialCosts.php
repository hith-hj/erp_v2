<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\AccountingEntry;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;

final class MaterialCosts
{
    public function allocate(User $actor, string $materialId, array $input): AccountingEntry
    {
        return app(AccountingService::class)->post($actor, array_replace($input, [
            'kind' => 'allocation', 'material_id' => $materialId,
        ]));
    }

    public function choices(User $actor): array
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        app(OperationalAccess::class)->authorize($actor, 'accounting.allocate');

        return [
            'allocationExpenses' => \App\Models\Operational\Expense::query()->orderBy('name')->limit(100)->pluck('name', 'id'),
            'allocationCurrencies' => \App\Models\Operational\Currency::query()->orderBy('code')->get(),
        ];
    }

    public function summary(User $actor, string $materialId): array
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        app(OperationalAccess::class)->authorize($actor, 'accounting.view');
        Material::query()->findOrFail($materialId);
        $totals = [];
        foreach (AccountingEntry::query()->where('material_id', $materialId)->with('expense')->lazyById(500) as $entry) {
            $amount = BigDecimal::of($entry->amount);
            if ($entry->kind === 'reversal') {
                $amount = $amount->negated();
            }
            $totals[$entry->expense_id] ??= ['name' => $entry->expense?->name, 'currencies' => []];
            $prior = $totals[$entry->expense_id]['currencies'][$entry->currency_id]['amount'] ?? '0';
            $totals[$entry->expense_id]['currencies'][$entry->currency_id] = [
                'code' => $entry->currency_code, 'amount' => (string) BigDecimal::of($prior)->plus($amount)->toScale(8),
            ];
        }

        return array_values($totals);
    }
}
