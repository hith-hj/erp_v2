import test from 'node:test';
import assert from 'node:assert/strict';
import tradePayment from '../../resources/js/trade-payment.js';

test('shows the remaining bill in the selected cashier currency and follows valid rate overrides', () => {
    const payment = tradePayment('2528.84112000', {
        local: { code: 'SYP', rate: '0.00607680' },
        euro: { code: 'EUR', rate: '1.00000000', sameCurrency: true },
        unavailable: { code: 'TRY', rate: null },
    }, 'local', '');
    assert.equal(payment.cashierOutstanding, '416146.84044233 SYP');
    payment.rateOverride = '0.01';
    assert.equal(payment.cashierOutstanding, '252884.112 SYP');
    payment.cashierId = 'euro';
    assert.equal(payment.cashierOutstanding, '—');
    payment.rateOverride = '';
    assert.equal(payment.cashierOutstanding, '2528.84112 EUR');
    payment.cashierId = 'unavailable';
    assert.equal(payment.cashierOutstanding, '—');
    payment.rateOverride = '0';
    assert.equal(payment.cashierOutstanding, '—');
});
