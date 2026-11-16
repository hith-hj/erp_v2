<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class BudgetReport extends OperationalModel
{
    protected $fillable = ['cutoff', 'currency_id', 'inputs', 'report', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(function (self $record): void {
            if ($record->isDirty(['cutoff', 'currency_id', 'inputs', 'report', 'request_key', 'fingerprint', 'created_by_user_id'])) {
                throw new LogicException('Saved position reports are immutable.');
            }
        });
        self::restoring(fn () => throw new LogicException('Saved position reports cannot be restored.'));
    }

    protected function casts(): array
    {
        return ['inputs' => 'array', 'report' => 'array'];
    }
}
