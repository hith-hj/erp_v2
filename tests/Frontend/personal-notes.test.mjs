import test from 'node:test';
import assert from 'node:assert/strict';
import personalNotes from '../../resources/js/personal-notes.js';

test('creates a note with the configured CSRF token even without a token meta element', async (t) => {
    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    globalThis.document = { querySelector: () => null };
    globalThis.window = { dispatchEvent: () => {} };
    t.after(() => { globalThis.document = previousDocument; globalThis.window = previousWindow; });
    const calls = [];
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        calls.push({ url, options });
        return { ok: true, json: async () => options.method === 'POST' ? { record: { id: 'new-note' } } : { records: { data: [{ id: 'new-note', name: 'Name' }], current_page: 1, last_page: 1 } } };
    });
    const notes = personalNotes({ url: '/notes', csrf: 'session-token', today: '2026-11-26', saved: 'Saved' });
    notes.create();
    notes.form.name = 'Name'; notes.form.description = 'Description';
    await notes.save();
    assert.equal(notes.error, '');
    assert.equal(notes.notice, 'Saved');
    assert.equal(notes.records[0].id, 'new-note');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'session-token');
    assert.equal(calls[0].options.credentials, 'same-origin');
    assert.equal(JSON.parse(calls[0].options.body).description, 'Description');
});

test('can load notes without a meta token and preserves the form when the server rejects saving', async (t) => {
    const previousDocument = globalThis.document;
    globalThis.document = { querySelector: () => null };
    t.after(() => { globalThis.document = previousDocument; });
    t.mock.method(globalThis, 'fetch', async (url, options) => ({ ok: !options.method,
        json: async () => options.method ? { message: 'Session expired' } : { records: { data: [], current_page: 1, last_page: 1 } },
    }));
    const notes = personalNotes({ url: '/notes', today: '2026-11-26' });
    await notes.load();
    assert.equal(notes.error, '');
    notes.create(); notes.form.name = 'Keep this';
    await notes.save();
    assert.equal(notes.error, 'Session expired');
    assert.equal(notes.form.name, 'Keep this');
    assert.equal(notes.busy, false);
});

test('calendar handles leap years, year boundaries and selected reminder dates', async () => {
    const notes = personalNotes({ url: '/notes', today: '2026-11-26' });
    notes.load = async () => {};
    notes.month = '2024-02';
    assert.equal(notes.days.filter(day => day.date).length, 29);
    assert.equal(notes.days.at(-1).date, '2024-02-29');
    notes.month = '2026-12';
    await notes.changeMonth(1);
    assert.equal(notes.month, '2027-01');
    await notes.selectDay('2027-01-15');
    notes.create();
    assert.equal(notes.form.reminder_date, '2027-01-15');
    await notes.selectDay('2027-01-15');
    assert.equal(notes.selectedDay, '');
});

test('list actions complete and delete the selected note without opening its editor', async (t) => {
    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    globalThis.document = { querySelector: () => null };
    globalThis.window = { dispatchEvent: () => {} };
    t.after(() => { globalThis.document = previousDocument; globalThis.window = previousWindow; });
    const calls = [];
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        calls.push({ url, options });
        return { ok: true, json: async () => options.method ? { record: {} } : { records: { data: [], current_page: 1, last_page: 1 }, calendar: {} } };
    });
    const notes = personalNotes({ url: '/notes', csrf: 'token', today: '2026-11-26' });
    for (const operation of ['complete', 'delete']) await notes.save(operation, { id: 'target', version: 3 });
    const writes = calls.filter(call => call.options.method);
    assert.deepEqual(writes.map(call => JSON.parse(call.options.body)), [{ operation: 'complete', version: 3 }, { operation: 'delete', version: 3 }]);
    assert.ok(writes.every(call => call.url === '/notes/target'));
    assert.equal(notes.form, null);
    assert.equal(notes.error, '');
});
