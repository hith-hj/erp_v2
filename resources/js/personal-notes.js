export default (config) => ({
    records: [], page: 1, lastPage: 1, status: 'active', form: null, busy: false, error: '', notice: '',
    view: 'list', month: config.today.slice(0, 7), selectedDay: '', calendar: {}, deleteTarget: null,
    get monthLabel() { return new Intl.DateTimeFormat(document.documentElement?.lang || 'ar', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${this.month}-01T00:00:00Z`)); },
    get weekdays() { return Array.from({ length: 7 }, (_, i) => new Intl.DateTimeFormat(document.documentElement?.lang || 'ar', { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 0, 4 + i)))); },
    get days() {
        const [year, month] = this.month.split('-').map(Number);
        const offset = new Date(Date.UTC(year, month - 1, 1)).getUTCDay();
        const count = new Date(Date.UTC(year, month, 0)).getUTCDate();
        return Array.from({ length: offset + count }, (_, i) => i < offset ? { key: `blank-${i}`, date: '', number: '' } : { key: `${this.month}-${i - offset + 1}`, date: `${this.month}-${String(i - offset + 1).padStart(2, '0')}`, number: i - offset + 1 });
    },
    async changeView(view) { this.view = view; this.selectedDay = ''; await this.load(1); },
    async changeMonth(delta) {
        const [year, month] = this.month.split('-').map(Number);
        this.month = new Date(Date.UTC(year, month - 1 + delta, 1)).toISOString().slice(0, 7);
        this.selectedDay = ''; await this.load(1);
    },
    async selectDay(day) { this.selectedDay = this.selectedDay === day ? '' : day; await this.load(1); },
    init() {
        const query = new URLSearchParams(location.search);
        if (query.has('note') || query.has('notes')) {
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('open-personal-notes', { detail: { id: query.get('note') } })));
        }
    },
    async request(url, options = {}) {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
        const token = config.csrf || document.querySelector('meta[name="csrf-token"]')?.content;
        if (token) headers['X-CSRF-TOKEN'] = token;
        const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join('\n') || data.message || config.failed);
        return data;
    },
    async launch(id) {
        this.form = null; this.deleteTarget = null; this.error = ''; this.notice = '';
        await this.load(1);
        if (id) await this.edit(id);
    },
    async load(page = 1) {
        this.busy = true; this.error = '';
        try {
            const filters = new URLSearchParams({ status: this.status, page });
            if (this.view === 'calendar') { filters.set('month', this.month); if (this.selectedDay) filters.set('day', this.selectedDay); }
            const data = await this.request(`${config.url}?${filters}`);
            this.records = data.records.data; this.page = data.records.current_page; this.lastPage = data.records.last_page;
            this.calendar = data.calendar || {};
            if (!this.records.length && this.page > 1) { await this.load(this.page - 1); }
        } catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
    create() { this.error = ''; this.notice = ''; this.deleteTarget = null; this.form = { name: '', description: '', reminder_date: this.selectedDay || config.today, status: 'active' }; },
    async edit(id) {
        this.busy = true; this.error = '';
        try { this.form = (await this.request(`${config.url}/${id}`)).record; }
        catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
    async save(operation = 'save', target = null) {
        if (this.busy) return;
        this.busy = true; this.error = ''; this.notice = '';
        const note = target || this.form;
        try {
            await this.request(note.id ? `${config.url}/${note.id}` : config.url, { method: note.id ? 'PUT' : 'POST', body: JSON.stringify(operation === 'save' ? { ...note, operation } : { operation, version: note.version }) });
            this.form = null;
            this.deleteTarget = null;
            await this.load(this.page);
            this.notice = config.saved;
            window.dispatchEvent(new CustomEvent('notifications-updated'));
        } catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
});
