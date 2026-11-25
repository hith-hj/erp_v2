import test from 'node:test';
import assert from 'node:assert/strict';
import inventoryValuation, { valuationAmount, formatValuation } from '../../resources/js/inventory-valuation.js';

test('valuation preserves exact products, half-up rounding and signed quantities', () => {
    assert.equal(valuationAmount('30', '4.125', '2'), 24750000000n);
    assert.equal(valuationAmount('1', '0.000000005', '1'), 1n);
    assert.equal(valuationAmount('-1', '0.000000005', '1'), -1n);
    assert.equal(formatValuation(valuationAmount('9999999999999999', '1', '1'), 8), '9999999999999999.00000000');
    assert.equal(valuationAmount('1', '', '1'), null);
    assert.equal(valuationAmount('1', '2', '0'), null);
});

test('editing inputs updates totals and currency changes clear old prices', () => {
    const state = inventoryValuation({ a: { quantity: '30', price: '4.125' } }, 'usd', { usd: 'USD', eur: 'EUR' }, '2');
    assert.equal(state.total, '247.500');
    state.rows.a.price = '2';
    assert.equal(state.total, '120.000');
    state.rate = '3';
    assert.equal(state.value('a'), '180.000');
    state.currency = 'eur';
    state.changeCurrency();
    assert.equal(state.code, 'EUR');
    assert.equal(state.incomplete, true);
    assert.equal(state.value('a'), '—');
});
