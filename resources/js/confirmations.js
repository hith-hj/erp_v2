export function installConfirmations(root) {
    const dialog = root.querySelector('[data-confirmation-dialog]');
    if (!dialog) return;

    const approved = new WeakSet();
    let pending = null;

    root.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form[data-confirm]')) return;
        if (approved.delete(form)) return;

        event.preventDefault();
        pending = { form, submitter: event.submitter };
        dialog.querySelector('[data-confirmation-message]').textContent = form.dataset.confirm;
        if (!dialog.open) dialog.showModal();
    });

    dialog.querySelector('[data-confirmation-cancel]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-confirmation-accept]').addEventListener('click', () => {
        const submission = pending;
        dialog.close();
        if (!submission || !submission.form.isConnected) return;
        approved.add(submission.form);
        submission.form.requestSubmit(submission.submitter ?? undefined);
        approved.delete(submission.form);
    });
    dialog.addEventListener('close', () => { if (!dialog.open) pending = null; });
}
