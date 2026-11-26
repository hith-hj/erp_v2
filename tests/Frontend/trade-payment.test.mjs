import test from 'node:test';
import assert from 'node:assert/strict';
import tradePayment from '../../resources/js/trade-payment.js';

test('previews both settlement currencies and the exact remaining bill or credit', () => {
    const payment = tradePayment('10', { drawer: { rate: '1.25', code: 'EUR', sameCurrency: false } },
        'drawer', '', 3, 'USD', '3');
    assert.equal(payment.preview.cash, '3.000 EUR');
    assert.equal(payment.preview.converted, '3.750 USD');
    assert.equal(payment.preview.remaining, '6.250 USD');
    payment.rateOverride = '4';
    assert.equal(payment.preview.exceeds, true);
    assert.equal(payment.preview.remaining, null);
});

test('return previews account for previous rounded returns and the original line total', () => {
    const payment = tradePayment('0.02', { drawer: { rate: '1', code: 'USD', sameCurrency: true } },
        'drawer', '', 8, 'USD', '0.04', [{
            id: 'line', input: '0.2', quantity: '0.3', unit_price: '0.33333333',
            total: '0.10000000', returned_quantity: '0.1', returned_amount: '0.03333333',
        }], 'refund');
    assert.equal(payment.returned.total, '0.06666667 USD');
    assert.equal(payment.returned.remaining, '0.00000000 USD');
    assert.equal(payment.preview.remaining, '0.00666667 USD');
    payment.quantities.line = '0.21';
    assert.equal(payment.returned, null);
});

test('shows the remaining bill in the selected cashier currency and follows valid rate overrides', () => {
    const payment = tradePayment('2528.84112000', {
        local: { code: 'SYP', rate: '0.00607680' },
        euro: { code: 'EUR', rate: '1.00000000', sameCurrency: true },
        unavailable: { code: 'TRY', rate: null },
    }, 'local', '', 2);
    assert.equal(payment.cashierOutstanding, '416146.84 SYP');
    payment.rateOverride = '0.01';
    assert.equal(payment.cashierOutstanding, '252884.11 SYP');
    payment.cashierId = 'euro';
    assert.equal(payment.cashierOutstanding, '—');
    payment.rateOverride = '';
    assert.equal(payment.cashierOutstanding, '2528.84 EUR');
    payment.cashierId = 'unavailable';
    assert.equal(payment.cashierOutstanding, '—');
    payment.rateOverride = '0';
    assert.equal(payment.cashierOutstanding, '—');
});
