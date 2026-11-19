import test from 'node:test';
import assert from 'node:assert/strict';
import { installPrinting } from '../../resources/js/printing.js';

function fixture() {
    const events = {};
    const detail = { open: false };
    const cell = (colSpan = 1, marked = false) => ({
        colSpan, marked,
        hasAttribute() { return this.marked; },
        setAttribute() { this.marked = true; },
        removeAttribute() { this.marked = false; },
    });
    const header = cell();
    const action = cell();
    const preexisting = cell(1, true);
    const summary = cell(2);
    const table = { rows: [{ cells: [cell(), header] }, { cells: [cell(), action] }, { cells: [summary] }, { cells: [cell(), preexisting] }] };
    header.cellIndex = 1;
    header.closest = () => table;
    const root = { querySelectorAll: selector => selector.includes('details') ? [detail] : [header] };
    installPrinting(root, { addEventListener: (name, callback) => { events[name] = callback; } });
    return { events, detail, header, action, summary, preexisting };
}

test('printing expands collapsed content and removes action columns only during printing', () => {
    const f = fixture();
    f.events.beforeprint();
    assert.equal(f.detail.open, true);
    assert.equal(f.header.marked, true);
    assert.equal(f.action.marked, true);
    assert.equal(f.summary.marked, false);
    f.events.afterprint();
    assert.equal(f.detail.open, false);
    assert.equal(f.header.marked, false);
    assert.equal(f.action.marked, false);
    assert.equal(f.preexisting.marked, true);
});

test('repeated preview events preserve the original screen state and allow another print', () => {
    const f = fixture();
    f.events.afterprint();
    f.events.beforeprint();
    f.events.beforeprint();
    f.events.afterprint();
    assert.equal(f.detail.open, false);
    f.events.beforeprint();
    assert.equal(f.detail.open, true);
    f.events.afterprint();
    assert.equal(f.detail.open, false);
});
