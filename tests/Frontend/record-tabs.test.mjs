import test from 'node:test';
import assert from 'node:assert/strict';
import recordTabs from '../../resources/js/record-tabs.js';

function environment(url = 'http://test.localhost/records/one', storage = new Map()) {
    globalThis.window = { location: { href: url }, history: { replaceState: (_state, _title, next) => { window.location.href = String(next); } } };
    globalThis.sessionStorage = { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) };
    globalThis.document = { documentElement: { dir: 'ltr' }, createElement: () => ({}) };
    const tabs = recordTabs(['details', 'history', 'maintenance'], 'details');
    tabs.init();
    return { tabs, storage };
}

test('deep links retain their panel after a form redirect and reject unknown panels', () => {
    const { tabs, storage } = environment('http://test.localhost/records/one?section=history');
    assert.equal(tabs.active, 'history');
    assert.equal(environment('http://test.localhost/records/one', storage).tabs.active, 'history');
    assert.equal(environment('http://test.localhost/records/one?section=forbidden', storage).tabs.active, 'details');
    assert.equal(environment('http://test.localhost/records/two', storage).tabs.active, 'details');
});

test('selecting a tab preserves filters and pagination and survives reload', () => {
    const { tabs, storage } = environment('http://test.localhost/records/one?search=steel&page=2');
    tabs.select('maintenance');
    const url = new URL(window.location.href);
    assert.equal(url.searchParams.get('search'), 'steel');
    assert.equal(url.searchParams.get('page'), '2');
    assert.equal(url.searchParams.get('section'), 'maintenance');
    assert.equal(environment(window.location.href, storage).tabs.active, 'maintenance');
    tabs.select('forbidden');
    assert.equal(tabs.active, 'maintenance');
});

test('arrow keys wrap and move focus in both reading directions', () => {
    const { tabs } = environment();
    let focused;
    tabs.$refs = Object.fromEntries(['details', 'history', 'maintenance'].map(key => [`tab-${key}`, { focus: () => { focused = key; } }]));
    tabs.move({ key: 'ArrowLeft' }, 'details');
    assert.equal(tabs.active, 'maintenance');
    assert.equal(focused, 'maintenance');
    document.documentElement.dir = 'rtl';
    tabs.move({ key: 'ArrowRight' }, 'details');
    assert.equal(tabs.active, 'maintenance');
    tabs.move({ key: 'Home' }, 'maintenance');
    assert.equal(focused, 'details');
    tabs.move({ key: 'End' }, 'details');
    assert.equal(focused, 'maintenance');
});

test('GET filters carry the current panel while POST payloads stay unchanged', () => {
    const { tabs } = environment();
    tabs.select('history');
    const inputs = [];
    const form = { method: 'get', querySelector: () => inputs[0], append: input => inputs.push(input) };
    tabs.preserveSection({ target: form });
    tabs.preserveSection({ target: form });
    assert.equal(inputs.length, 1);
    assert.deepEqual(inputs[0], { type: 'hidden', name: 'section', value: 'history' });
    tabs.preserveSection({ target: { method: 'post' } });
});

test('unavailable browser storage does not prevent selecting a panel', () => {
    const { tabs } = environment();
    globalThis.sessionStorage = { getItem: () => { throw new Error('unavailable'); }, setItem: () => { throw new Error('unavailable'); } };
    tabs.init();
    tabs.select('history');
    assert.equal(tabs.active, 'history');
});
