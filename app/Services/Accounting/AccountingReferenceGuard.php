<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\AccountingEntry;
use App\Models\Operational\BudgetReport;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Material;
use App\Models\Operational\OperationalModel;
use Illuminate\Validation\ValidationException;

final class AccountingReferenceGuard
{
    public function archive(OperationalModel $record): void
    {
        $column = match (true) {
            $record instanceof Expense => 'expense_id', $record instanceof Material => 'material_id',
            $record instanceof Currency => 'currency_id', default => null,
        };
        $used = $column !== null && AccountingEntry::withTrashed()->where($column, $record->id)->exists();
        if ($record instanceof Currency) {
            $used = $used || AccountingEntry::withTrashed()->where('rate_base_id', $record->id)->exists()
                || BudgetReport::withTrashed()->where('currency_id', $record->id)->exists();
        }
        if ($used) {
            throw ValidationException::withMessages(['record' => __('Records referenced by accounting history cannot be archived.')]);
        }
    }
}
