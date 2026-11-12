export default (url, initialDomain, messages) => ({
    domain: initialDomain,
    status: 'idle',
    message: '',
    revision: 0,
    timer: null,
    init() {
        if (this.domain) this.scheduleCheck();
    },
    scheduleCheck() {
        clearTimeout(this.timer);
        const revision = ++this.revision;
        this.status = 'checking';
        this.message = messages.checking;
        this.timer = setTimeout(() => this.check(revision), 350);
    },
    async check(revision) {
        try {
            const target = new URL(url, window.location.origin);
            target.searchParams.set('domain', this.domain);
            const response = await fetch(target, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            const data = await response.json();
            if (revision !== this.revision) return;
            if (response.ok && data.available === true) {
                this.status = 'available';
                this.message = `${data.domain}: ${messages.available}`;
            } else {
                this.status = 'unavailable';
                this.message = data.errors?.domain?.[0] || messages.failed;
            }
        } catch {
            if (revision !== this.revision) return;
            this.status = 'error';
            this.message = messages.failed;
        }
    },
});
