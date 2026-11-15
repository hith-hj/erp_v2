<?php

declare(strict_types=1);

use App\Services\Finance\DocumentAmounts;

it('rounds each line before summing document totals', function () {
    $amounts = new DocumentAmounts;
    $line = $amounts->line('0.00000001', '0.5');
    expect($line)->toBe('0.00000001');
    expect($amounts->total([$line, $line]))->toBe('0.00000002');
    expect($amounts->line('1.2345', '2.3456'))->toBe('2.89564320');
});

it('uses the suggested cross rate or an optional override without floats', function () {
    $amounts = new DocumentAmounts;
    $suggested = $amounts->suggestedRate('1.1', '1');
    expect($amounts->settlement('100', $suggested))->toBe([
        'amount' => '100.00000000', 'rate' => '1.10000000', 'credited' => '110.00000000', 'overridden' => false,
    ]);
    expect($amounts->settlement('100', $suggested, '1.2')['credited'])->toBe('120.00000000');
    expect($amounts->settlement('1', '1', null, true)['credited'])->toBe('1.00000000');
});

it('rejects invalid monetary values', function (string $value) {
    expect(fn () => (new DocumentAmounts)->settlement($value, '1'))->toThrow(InvalidArgumentException::class);
})->with(['0', '-1', '1e2', '0.123456789', 'NaN', '10000000000000000']);

it('rejects zero credit and same-currency exchange overrides', function () {
    $amounts = new DocumentAmounts;
    expect(fn () => $amounts->settlement('0.00000001', '0.00000001'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $amounts->settlement('1', '1', '2', true))->toThrow(InvalidArgumentException::class);
    expect(fn () => $amounts->suggestedRate('0.00000001', '100'))->toThrow(InvalidArgumentException::class);
});

it('sums large exact line products without narrowing them to input price precision', function () {
    $amounts = new DocumentAmounts;
    $line = $amounts->line('1000000000000000', '1000000000000000');
    expect($amounts->total([$line, $line]))->toBe('2000000000000000000000000000000.00000000');
});
