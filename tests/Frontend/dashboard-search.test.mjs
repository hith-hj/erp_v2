import test from 'node:test';
import assert from 'node:assert/strict';
import dashboardSearch from '../../resources/js/dashboard-search.js';

const messages = { short: 'Keep typing', loading: 'Searching', error: 'Retry' };
function setup() {
    globalThis.window = { location: { origin: 'http://test.localhost' } };
    return dashboardSearch('/dashboard/search', '', messages);
}

test('debounces typing and avoids requests for short queries', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const calls = [];
    t.mock.method(globalThis, 'fetch', async (url) => {
        calls.push(String(url));
        return { ok: true, json: async () => ({ html: '<p>Latest</p>' }) };
    });
    const search = setup();
    search.schedule('a');
    t.mock.timers.tick(500);
    assert.equal(calls.length, 0);
    assert.equal(search.message, 'Keep typing');
    search.schedule('st');
    t.mock.timers.tick(200);
    search.schedule('steel');
    t.mock.timers.tick(299);
    assert.equal(calls.length, 0);
    t.mock.timers.tick(1);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(calls.length, 1);
    assert.equal(new URL(calls[0]).searchParams.get('search'), 'steel');
    assert.equal(search.html, '<p>Latest</p>');
    search.destroy();
});

test('ignores late responses after a newer search or clearing the input', async (t) => {
    const pending = [];
    t.mock.method(globalThis, 'fetch', (_url, options) => new Promise(resolve => pending.push({ resolve, signal: options.signal })));
    const search = setup();
    search.query = 'old';
    const old = search.run();
    search.query = 'new';
    const current = search.run();
    assert.equal(pending[0].signal.aborted, true);
    pending[1].resolve({ ok: true, json: async () => ({ html: 'new result' }) });
    await current;
    pending[0].resolve({ ok: true, json: async () => ({ html: 'old result' }) });
    await old;
    assert.equal(search.html, 'new result');
    search.query = 'pending';
    const last = search.run();
    let focused = false;
    search.$refs = { input: { focus: () => { focused = true; } } };
    search.clear();
    pending[2].resolve({ ok: true, json: async () => ({ html: 'stale result' }) });
    await last;
    assert.equal(search.html, '');
    assert.equal(search.status, 'short');
    assert.equal(focused, true);
    search.destroy();
});

test('shows recoverable errors for failed or unexpected responses', async (t) => {
    const search = setup();
    search.query = 'steel';
    const fetchMock = t.mock.method(globalThis, 'fetch', async () => ({ ok: false }));
    await search.run();
    assert.equal(search.status, 'error');
    assert.equal(search.message, 'Retry');
    fetchMock.mock.mockImplementation(async () => ({ ok: true, json: async () => ({ html: 'Recovered' }) }));
    await search.run();
    assert.equal(search.status, 'ready');
    assert.equal(search.html, 'Recovered');
    search.destroy();
});
