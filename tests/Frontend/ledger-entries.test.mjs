import test from 'node:test';
import assert from 'node:assert/strict';
import ledgerEntries from '../../resources/js/ledger-entries.js';

test('ledger rows preserve saved values, cap additions and total exact cashier amounts', () => {
    const choices = { cashiers: [{ id: 'safe', currency_id: 'usd' }], currencies: [{ id: 'usd', code: 'USD' }], accounts: [] };
    const editor = ledgerEntries(choices, [{ cashier_id: 'safe', credit: '0.10000001', debit: '', currency_id: 'usd' }], 'safe');
    editor.init();
    editor.count = 1;
    editor.add();
    editor.rows[1].credit = '0.2';
    assert.equal(editor.totals[0].credit, '0.30000001');
    editor.count = 100;
    editor.add();
    assert.equal(editor.rows.length, 50);
    assert.equal(new Set(editor.rows.map(row => row.id)).size, 50);
    editor.rows = editor.rows.slice(0, 1);
    editor.remove(editor.rows[0].id);
    assert.equal(editor.rows.length, 1);
});

test('arrow navigation follows table cells in both directions and skips disabled inputs', () => {
    let focused;
    const control = name => ({ focus() { focused = name; } });
    const rows = [0, 1].map(row => ({ cells: [0, 1, 2].map(column => ({ querySelector() { return column === 1 ? null : control(`${row}:${column}`); } })) }));
    const cell = { cellIndex: 0, parentElement: rows[0] };
    const event = { key: 'ArrowRight', target: { closest() { return cell; } },
        currentTarget: { querySelectorAll() { return rows; } }, preventDefault() {} };
    globalThis.document = { documentElement: { dir: 'ltr' } };
    const editor = ledgerEntries({}, null, null);
    editor.navigate(event);
    assert.equal(focused, '0:2');
    event.key = 'ArrowDown';
    editor.navigate(event);
    assert.equal(focused, '1:0');
    document.documentElement.dir = 'rtl';
    event.key = 'ArrowLeft';
    editor.navigate(event);
    assert.equal(focused, '0:2');
    delete globalThis.document;
});

test('Enter at the end adds one row and focuses its account despite the bulk row count', () => {
    const editor = ledgerEntries({ cashiers: [], currencies: [] }, null, null);
    editor.init();
    editor.count = 8;
    let focused = false;
    editor.$nextTick = callback => callback();
    const last = { disabled: false, type: 'text', matches: () => true };
    const body = { querySelectorAll: () => [last], querySelector: () => ({ focus() { focused = true; } }) };
    const event = { key: 'Enter', target: last, currentTarget: body, preventDefault() {} };
    editor.navigate(event);
    assert.equal(editor.rows.length, 2);
    assert.equal(focused, true);
    editor.rows = Array.from({ length: 50 }, (_, id) => ({ id }));
    focused = false;
    editor.navigate(event);
    assert.equal(editor.rows.length, 50);
    assert.equal(focused, false);
});
