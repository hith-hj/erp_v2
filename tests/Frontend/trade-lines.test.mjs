import test from 'node:test';
import assert from 'node:assert/strict';
import tradeLines, { gridDestination, lineAmount } from '../../resources/js/trade-lines.js';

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

test('line totals round half up at eight places without floating point loss', () => {
    assert.equal(lineAmount({ quantity: '0.00000001', unit_price: '0.5' }), 1n);
    assert.equal(lineAmount({ quantity: '9999999999999999', unit_price: '1' }), 999999999999999900000000n);
    const table = tradeLines([{ quantity: '0.1', unit_price: '0.2' }, { quantity: '3', unit_price: '2.1' }], {});
    assert.equal(table.total, '6.320');
    assert.equal(table.lineTotal({ quantity: '1', unit_price: '1.2345' }), '1.235');
    assert.equal(table.lineTotal({quantity: '', unit_price: ''}), '—');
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
