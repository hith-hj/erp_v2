import test from 'node:test';
import assert from 'node:assert/strict';
import { installConfirmations } from '../../resources/js/confirmations.js';

function fixture() {
    const handlers = {};
    const cancel = { addEventListener: (_, fn) => { handlers.cancel = fn; } };
    const accept = { addEventListener: (_, fn) => { handlers.accept = fn; } };
    const message = { textContent: '' };
    const dialog = {
        open: false,
        querySelector: selector => selector.includes('message') ? message : selector.includes('cancel') ? cancel : accept,
        showModal() { this.open = true; },
        close() { this.open = false; handlers.close(); },
        addEventListener: (_, fn) => { handlers.close = fn; },
    };
    const root = { querySelector: () => dialog, addEventListener: (_, fn) => { handlers.submit = fn; } };
    let submissions = 0;
    let submittedWith;
    const form = {
        dataset: { confirm: 'Delete "A < B"?' }, isConnected: true,
        matches: () => true,
        requestSubmit(submitter) { submittedWith = submitter; submit(submitter); },
    };
    function submit(submitter) {
        let prevented = false;
        handlers.submit({ target: form, submitter, preventDefault() { prevented = true; } });
        if (!prevented) submissions++;
    }
    installConfirmations(root);
    return { handlers, form, dialog, message, submit, count: () => submissions, submitter: () => submittedWith };
}

test('holds submission until confirmed and preserves the original submit button', () => {
    const f = fixture();
    const button = {};
    f.submit(button);
    assert.equal(f.count(), 0);
    assert.equal(f.dialog.open, true);
    assert.equal(f.message.textContent, 'Delete "A < B"?');
    f.handlers.accept();
    assert.equal(f.count(), 1);
    assert.equal(f.submitter(), button);
    f.submit(button);
    assert.equal(f.count(), 1);
    assert.equal(f.dialog.open, true);
});

test('cancel and escape never submit the form', () => {
    const f = fixture();
    f.submit();
    f.handlers.cancel();
    assert.equal(f.count(), 0);
    f.submit();
    f.dialog.close();
    assert.equal(f.count(), 0);
});

test('does not submit forms removed while the dialog is open', () => {
    const f = fixture();
    f.submit();
    f.form.isConnected = false;
    f.handlers.accept();
    assert.equal(f.count(), 0);
});

test('does not open for a submission already blocked by the form', () => {
    const f = fixture();
    f.handlers.submit({ target: f.form, defaultPrevented: true });
    assert.equal(f.dialog.open, false);
});
