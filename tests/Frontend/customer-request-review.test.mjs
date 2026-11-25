import test from 'node:test';
import assert from 'node:assert/strict';
import customerRequestReview from '../../resources/js/customer-request-review.js';

const review = (overrides = {}) => customerRequestReview({
    quantities: ['0.5', '2'], prices: ['', '3'], currencyId: '', currencies: { usd: 'USD', eur: 'EUR' },
    availability: { steel: '7' }, stockWarnings: {}, refreshUrl: '/availability', moneyPlaces: 8, ...overrides,
});

test('previews rounded line totals, requires every price and clears prices on currency changes', () => {
    const request = review();
    request.changeCurrency('usd');
    assert.equal(request.total, null);
    assert.equal(request.canAccept, false);
    request.prices[0] = '0.00000001';
    assert.equal(request.currencyCode, 'USD');
    assert.equal(request.total, '6.00000001');
    assert.equal(request.canAccept, true);
    request.changeCurrency('eur');
    assert.deepEqual(request.prices, ['', '']);
    assert.equal(request.canAccept, false);
});

test('blocks posting during a refresh, on failure, with a stock warning or after another review', async (t) => {
    const request = review({ currencyId: 'usd', prices: ['0', '3'], stockWarnings: { steel: 'insufficient' } });
    assert.equal(request.canAccept, false);
    let complete;
    const fetch = t.mock.method(globalThis, 'fetch', () => new Promise(resolve => { complete = resolve; }));
    const refreshing = request.refresh();
    assert.equal(request.canAccept, false);
    complete({ ok: false });
    await refreshing;
    assert.equal(request.error, true);
    assert.equal(request.canAccept, false);

    fetch.mock.mockImplementation(async () => ({ ok: true, json: async () => ({
        availability: { steel: '9' }, stockWarnings: {}, status: 'submitted',
    }) }));
    await request.refresh();
    assert.equal(request.canAccept, true);
    assert.deepEqual(request.availability, { steel: '9' });

    fetch.mock.mockImplementation(async () => ({ ok: true, json: async () => ({
        availability: {}, stockWarnings: {}, status: 'accepted',
    }) }));
    await request.refresh();
    assert.equal(request.alreadyReviewed, true);
    assert.equal(request.canAccept, false);
});
