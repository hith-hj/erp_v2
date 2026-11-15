<?php

declare(strict_types=1);

namespace App\Services\Finance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Exact document and settlement calculations; inputs and outputs never use floats. */
final class DocumentAmounts
{
    public function line(string $quantity, string $price): string
    {
        return (string) $this->decimal($quantity, true)->multipliedBy($this->decimal($price))->toScale(8, RoundingMode::HalfUp);
    }

    /** @param list<string> $roundedLines */
    public function total(array $roundedLines): string
    {
        $total = BigDecimal::zero();
        foreach ($roundedLines as $line) {
            if (! preg_match('/^(?:0|[1-9][0-9]{0,39})(?:\.[0-9]{1,8})?$/D', $line)) {
                throw new InvalidArgumentException('Invalid rounded line total.');
            }
            $total = $total->plus(BigDecimal::of($line));
        }

        return (string) $total->toScale(8);
    }

    public function suggestedRate(string $cashierRate, string $billRate): string
    {
        $rate = $this->decimal($cashierRate, true)->dividedBy($this->decimal($billRate, true), 8, RoundingMode::HalfUp);
        if ($rate->isZero()) {
            throw new InvalidArgumentException('The suggested rate rounds to zero.');
        }

        return (string) $rate;
    }

    /** @return array{amount: string, rate: string, credited: string, overridden: bool} */
    public function settlement(string $amount, string $suggestedRate, ?string $override = null, bool $sameCurrency = false): array
    {
        $suggested = $this->decimal($suggestedRate, true)->toScale(8);
        $rate = $override === null ? $suggested : $this->decimal($override, true)->toScale(8);
        if ($sameCurrency && (! $rate->isEqualTo(1) || ! $suggested->isEqualTo(1))) {
            throw new InvalidArgumentException('Same-currency settlement requires rate 1.');
        }
        $paid = $this->decimal($amount, true)->toScale(8);
        $credited = $paid->multipliedBy($rate)->toScale(8, RoundingMode::HalfUp);
        if ($credited->isZero()) {
            throw new InvalidArgumentException('The payment rounds to zero bill credit.');
        }

        return ['amount' => (string) $paid, 'rate' => (string) $rate, 'credited' => (string) $credited, 'overridden' => $override !== null];
    }

    private function decimal(string $value, bool $positive = false): BigDecimal
    {
        if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', $value)) {
            throw new InvalidArgumentException('Expected a fixed-point amount with at most eight decimal places.');
        }
        $decimal = BigDecimal::of($value);
        if ($positive && $decimal->isZero()) {
            throw new InvalidArgumentException('Expected a positive amount.');
        }

        return $decimal;
    }
}
