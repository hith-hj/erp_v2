import test from 'node:test';
import assert from 'node:assert/strict';
import partnerCash from '../../resources/js/partner-cash.js';

const roles = { customer: ['customer'], vendor: ['vendor'], both: ['customer', 'vendor'] };
const cashiers = { dollar: 'USD', euro: 'EUR' };

test('single-role partners select their account and dual-role partners require a choice', () => {
    const form = partnerCash(roles, cashiers, { partner: 'vendor', cashier: 'dollar' });
    form.init();
    assert.equal(form.role, 'vendor');
    assert.equal(form.currency, 'USD');
    form.partner = 'customer';
    form.partnerChanged();
    assert.equal(form.role, 'customer');
    const dual = partnerCash(roles, cashiers, { partner: 'both' });
    dual.init();
    assert.equal(dual.role, '');
});

test('conversion appears only for different currencies and changing selections clears stale rates', () => {
    const form = partnerCash(roles, cashiers, { cashier: 'dollar' });
    form.init();
    assert.equal(form.converting, false);
    form.currency = 'EUR';
    form.currencyChanged();
    assert.equal(form.converting, true);
    form.rate = '0.9';
    form.cashier = 'euro';
    form.cashierChanged();
    assert.equal(form.currency, 'EUR');
    assert.equal(form.converting, false);
    assert.equal(form.rate, '');
    form.cashier = '';
    form.cashierChanged();
    assert.equal(form.converting, false);
});

test('validation redisplay preserves a deliberate foreign currency and override', () => {
    const form = partnerCash(roles, cashiers, {
        partner: 'both', role: 'vendor', cashier: 'dollar', currency: 'EUR', rate: '0.95',
    });
    form.init();
    assert.equal(form.role, 'vendor');
    assert.equal(form.currency, 'EUR');
    assert.equal(form.rate, '0.95');
    assert.equal(form.converting, true);
    form.currency = 'USD';
    form.currencyChanged();
    assert.equal(form.rate, '');
    assert.equal(form.converting, false);
});
