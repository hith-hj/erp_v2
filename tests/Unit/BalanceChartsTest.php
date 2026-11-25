<?php

declare(strict_types=1);

use App\Support\BalanceCharts;

it('keeps chart currencies and gross partner obligations separate with exact totals', function () {
    $chart = BalanceCharts::build([
        ['name' => 'One', 'currency_id' => 'usd', 'currency' => 'USD', 'owed_to_us' => '100.00000001', 'we_owe' => '20', 'balance' => '80.00000001'],
        ['name' => 'Two', 'currency_id' => 'usd', 'currency' => 'USD', 'owed_to_us' => '0', 'we_owe' => '50', 'balance' => '-50'],
        ['name' => 'Three', 'currency_id' => 'syp', 'currency' => 'SYP', 'owed_to_us' => '9000000000000000', 'we_owe' => '0', 'balance' => '9000000000000000'],
    ], 'customer');
    expect($chart)->toHaveCount(2)
        ->and($chart['usd']['owed_to_us'])->toBe('100.00000001')
        ->and($chart['usd']['we_owe'])->toBe('70.00000000')
        ->and($chart['usd']['rows'][0]['owed_to_us_width'])->toBe('100.0000')
        ->and($chart['syp']['rows'][0]['owed_to_us_width'])->toBe('100.0000');
});

it('draws signed capital around zero and handles zero-only reports', function () {
    $row = ['name' => 'One', 'currency_id' => 'usd', 'currency' => 'USD', 'owed_to_us' => '0', 'we_owe' => '0', 'balance' => '-10'];
    $chart = BalanceCharts::build([$row], 'capital');
    expect($chart['usd']['rows'][0]['negative'])->toBeTrue()->and($chart['usd']['rows'][0]['balance_width'])->toBe('50.0000');
    $row['balance'] = '0';
    expect(BalanceCharts::build([$row], 'capital')['usd']['rows'][0]['balance_width'])->toBe('0')
        ->and(BalanceCharts::build([], 'capital'))->toBe([]);
});
