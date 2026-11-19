export default (url, initialQuery, messages) => ({
    query: initialQuery,
    active: false,
    status: 'idle',
    html: '',
    revision: 0,
    timer: null,
    controller: null,
    schedule(value) {
        this.query = value;
        this.cancel();
        this.active = true;
        this.html = '';
        this.status = this.query.trim().length < 2 ? 'short' : 'loading';
        if (this.status === 'short') return;
        const revision = this.revision;
        this.timer = setTimeout(() => this.search(revision), 300);
    },
    run() {
        this.schedule(this.query);
        clearTimeout(this.timer);
        if (this.status !== 'short') return this.search(this.revision);
    },
    async search(revision) {
        const controller = new AbortController();
        this.controller = controller;
        try {
            const target = new URL(url, window.location.origin);
            target.searchParams.set('search', this.query.trim());
            const response = await fetch(target, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Search failed');
            const data = await response.json();
            if (revision !== this.revision) return;
            if (typeof data.html !== 'string') throw new Error('Invalid search response');
            this.html = data.html;
            this.status = 'ready';
        } catch (error) {
            if (revision !== this.revision || error.name === 'AbortError') return;
            this.status = 'error';
        }
    },
    get message() {
        return messages[this.status] ?? '';
    },
    clear() {
        this.schedule('');
        this.$refs.input.focus();
    },
    cancel() {
        clearTimeout(this.timer);
        this.controller?.abort();
        this.revision++;
    },
    destroy() {
        this.cancel();
    },
});
