<?php

declare(strict_types=1);

use App\Support\DecimalDisplay;

it('formats exact decimals to three places without changing financial precision', function () {
    expect(DecimalDisplay::format('1.23450000'))->toBe('1.235')
        ->and(DecimalDisplay::format('0.66666667'))->toBe('0.667')
        ->and(DecimalDisplay::format('9999999999999999.99999999'))->toBe('10000000000000000.000')
        ->and(DecimalDisplay::format('-1.2345'))->toBe('-1.235')
        ->and(DecimalDisplay::format('0'))->toBe('0.000')
        ->and(DecimalDisplay::format(null))->toBe('—');
});
