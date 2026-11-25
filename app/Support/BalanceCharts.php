<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Presentation data derived only from the authorized report rows. */
final class BalanceCharts
{
    public static function build(array $rows, string $kind): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $id = $row['currency_id'];
            $groups[$id] ??= ['currency' => $row['currency'], 'rows' => [], 'maximum' => BigDecimal::zero(),
                'balance' => BigDecimal::zero(), 'owed_to_us' => BigDecimal::zero(), 'we_owe' => BigDecimal::zero()];
            $group = &$groups[$id];
            foreach (['balance', 'owed_to_us', 'we_owe'] as $field) {
                $group[$field] = $group[$field]->plus($row[$field]);
            }
            foreach ($kind === 'capital' ? ['balance'] : ['owed_to_us', 'we_owe'] as $field) {
                $absolute = BigDecimal::of($row[$field])->abs();
                if ($absolute->isGreaterThan($group['maximum'])) {
                    $group['maximum'] = $absolute;
                }
            }
            $group['rows'][] = $row;
            unset($group);
        }
        foreach ($groups as &$group) {
            foreach ($group['rows'] as &$row) {
                foreach ($kind === 'capital' ? ['balance'] : ['owed_to_us', 'we_owe'] as $field) {
                    $row[$field.'_width'] = $group['maximum']->isZero() ? '0' : (string) BigDecimal::of($row[$field])->abs()
                        ->multipliedBy($kind === 'capital' ? 50 : 100)->dividedBy($group['maximum'], 4, RoundingMode::HalfUp);
                }
                $row['negative'] = BigDecimal::of($row['balance'])->isNegative();
            }
            unset($row);
            foreach (['balance', 'owed_to_us', 'we_owe'] as $field) {
                $group[$field] = (string) $group[$field]->toScale(8);
            }
            $group['maximum'] = (string) $group['maximum'];
        }
        unset($group);

        return $groups;
    }
}
