import test from 'node:test';
import assert from 'node:assert/strict';
import tradeLines, { gridDestination, lineAmount, availableQuantity } from '../../resources/js/trade-lines.js';

test('price cards match unit and currency and manual edits can clear their selection', () => {
    const row = { material_id: 'm', unit_id: 'pc', unit_price: '', price_card_id: 'retail' };
    const table = tradeLines([row], {}, { currencyId: 'usd' }, 3, { m: [
        { id: 'retail', unit_id: 'pc', currency_id: 'usd', price: '12.125' },
        { id: 'foreign', unit_id: 'pc', currency_id: 'eur', price: '9' },
        { id: 'box', unit_id: 'box', currency_id: 'usd', price: '100' },
    ] });
    assert.deepEqual(table.cardsFor(row).map(card => card.id), ['retail']);
    table.selectCard(row);
    assert.equal(row.unit_price, '12.125');
    table.clearCard(row);
    assert.equal(row.unit_price, '');
    assert.equal(row.price_card_id, '');
    row.unit_price = '7';
    table.clearCard(row);
    assert.equal(row.unit_price, '7');
});

test('arrow navigation respects table boundaries and RTL visual direction', () => {
    assert.deepEqual(gridDestination('ArrowDown', 0, 2, 3), [1, 2]);
    assert.deepEqual(gridDestination('ArrowUp', 2, 1, 3), [1, 1]);
    assert.deepEqual(gridDestination('ArrowRight', 0, 1, 3), [0, 2]);
    assert.deepEqual(gridDestination('ArrowRight', 0, 1, 3, true), [0, 0]);
    assert.equal(gridDestination('ArrowUp', 0, 1, 3), null);
    assert.equal(gridDestination('ArrowLeft', 0, 0, 3), null);
    assert.equal(gridDestination('ArrowDown', 2, 1, 3), null);
    assert.deepEqual(gridDestination('ArrowRight', 0, 4, 3, false, 6), [0, 5]);
    assert.equal(gridDestination('ArrowRight', 0, 5, 3, false, 6), null);
});

test('stacked editors preserve native arrow and select keys while Enter adds rows from inputs', (t) => {
    const previous = globalThis.getComputedStyle;
    globalThis.getComputedStyle = () => ({ display: 'block', direction: 'rtl' });
    t.after(() => { globalThis.getComputedStyle = previous; });
    const editor = tradeLines([], {});
    editor.$refs = { lines: {} };
    editor.$nextTick = callback => callback();
    editor.focus = () => {};
    let prevented = 0;
    const event = (key, tagName) => ({
        key, target: { tagName, matches: () => true, dataset: { row: '0', column: '3' } },
        preventDefault() { prevented++; },
    });
    editor.navigate(event('ArrowLeft', 'INPUT'));
    editor.navigate(event('Enter', 'SELECT'));
    assert.equal(prevented, 0);
    editor.navigate(event('Enter', 'INPUT'));
    assert.equal(prevented, 1);
    assert.equal(editor.rows.length, 2);
});

test('line totals round half up at eight places without floating point loss', () => {
    assert.equal(lineAmount({ quantity: '0.00000001', unit_price: '0.5' }), 1n);
    assert.equal(lineAmount({ quantity: '9999999999999999', unit_price: '1' }), 999999999999999900000000n);
    const table = tradeLines([{ quantity: '0.1', unit_price: '0.2' }, { quantity: '3', unit_price: '2.1' }], {});
    assert.equal(table.total, '6.320');
    assert.equal(table.lineTotal({ quantity: '1', unit_price: '1.2345' }), '1.235');
    assert.equal(table.lineTotal({quantity: '', unit_price: ''}), '—');
});

test('the money display setting controls draft totals from whole units through eight places', () => {
    const rows = [{ quantity: '1', unit_price: '1.23500001' }];
    assert.equal(tradeLines(rows, {}, null, 0).total, '1');
    assert.equal(tradeLines(rows, {}, null, 2).lineTotal(rows[0]), '1.24');
    assert.equal(tradeLines(rows, {}, null, 8).total, '1.23500001');
});

test('material change selects its default unit and rows stay within limits', () => {
    const table = tradeLines([], { m: [{ id: 'u1' }, { id: 'u2', default: true }] });
    table.$nextTick = callback => callback();
    table.focus = () => {};
    table.changeMaterial(Object.assign(table.rows[0], {material_id: 'm'}));
    assert.equal(table.rows[0].unit_id, 'u2');
    table.add(5);
    assert.equal(table.rows.length, 6);
    for (let i = 0; i < 5; i++) table.add(30);
    assert.equal(table.rows.length, 100);
    table.rows = [table.rows[0]];
    table.remove(0);
    assert.equal(table.rows.length, 1);
    assert.equal(table.rows[0].material_id, '');
});

test('Enter adds a final row without submitting and F2 preserves native editing', () => {
    const table = tradeLines([], {});
    table.$nextTick = callback => callback();
    let focused, prevented = 0;
    table.focus = (...cell) => { focused = cell; };
    const field = { matches: () => true, dataset: { row: '0', column: '3' } };
    const event = key => ({ key, target: field, preventDefault() { prevented++; } });
    table.navigate(event('Enter'));
    assert.equal(table.rows.length, 2);
    assert.deepEqual(focused, [1, 3]);
    table.navigate(event('F2'));
    table.navigate(event('ArrowDown'));
    assert.equal(prevented, 2);
    table.navigate(event('Escape'));
    assert.equal(field.dataset.editing, undefined);
});


test('sale availability uses exact unit conversion and combines duplicate material rows', () => {
    assert.equal(availableQuantity('10', '2'), '5.000');
    assert.equal(availableQuantity('1', '3'), '0.333');
    assert.equal(availableQuantity('999999999999999999999999', '1'), '999999999999999999999999.000');
    const table = tradeLines([{ material_id: 'm', unit_id: 'box', quantity: '2' }, { material_id: 'm', unit_id: 'pc', quantity: '2' }],
        { m: [{ id: 'pc', rate: '1', code: 'PC' }, { id: 'box', rate: '4', code: 'BOX' }] },
        { kind: 'sale', inventoryId: 'i', materials: { m: 'Steel', empty: 'Empty' }, availability: { m: '10', empty: '0' } });
    assert.deepEqual(table.choices(), [{ id: 'm', name: 'Steel' }]);
    assert.equal(table.materialLabel(table.choices()[0]), 'Steel · 10.000 PC');
    assert.equal(table.available(table.rows[0]), '2.500');
    assert.equal(table.exceedsStock(table.rows[0]), false);
    table.rows[1].quantity = '2.00000001';
    assert.equal(table.exceedsStock(table.rows[0]), true);
    table.kind = 'purchase';
    assert.equal(table.choices().length, 2);
    assert.equal(table.exceedsStock(table.rows[0]), false);
});

test('availability refresh ignores stale inventory responses and reports failures', async () => {
    const oldFetch = globalThis.fetch, oldWindow = globalThis.window;
    const pending = [];
    globalThis.window = { location: { origin: 'http://test.localhost' } };
    globalThis.fetch = () => new Promise(resolve => pending.push(resolve));
    try {
        const table = tradeLines([], {}, { kind: 'sale', inventoryId: 'first', url: '/documents/create' });
        const first = table.refreshMaterials();
        table.inventoryId = 'second';
        const second = table.refreshMaterials();
        pending[1]({ ok: true, json: async () => ({ materials: { b: 'Second' }, materialUnits: {}, availability: { b: '2' } }) });
        await second;
        pending[0]({ ok: true, json: async () => ({ materials: { a: 'First' }, materialUnits: {}, availability: { a: '1' } }) });
        await first;
        assert.deepEqual(table.choices(), [{ id: 'b', name: 'Second' }]);
        assert.equal(table.loading, false);
        globalThis.fetch = async () => { throw new Error('Offline'); };
        await table.refreshMaterials();
        assert.equal(table.availabilityError, true);
        assert.equal(table.loading, false);
        assert.equal(table.available({ material_id: 'b' }), '—');
    } finally { globalThis.fetch = oldFetch; globalThis.window = oldWindow; }
});
