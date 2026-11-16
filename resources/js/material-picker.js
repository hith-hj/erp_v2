export default function materialPicker(config) {
    return {
        open: false, query: '', highlighted: 0, timer: null, placement: '',
        matches() {
            const query = this.query.trim().toLocaleLowerCase();
            return config.choices().filter(material => material.name.toLocaleLowerCase().includes(query));
        },
        selectedLabel() {
            const id = config.selected();
            return id ? config.label(id) : this.query;
        },
        position() {
            if (!this.open) return;
            const rect = this.$refs.input.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            const height = Math.max(80, Math.min(256, below >= 160 ? below - 8 : rect.top - 8));
            this.placement = `left:${rect.left}px;width:${rect.width}px;max-height:${height}px;${below >= 160 ? `top:${rect.bottom + 4}px` : `bottom:${window.innerHeight - rect.top + 4}px`}`;
        },
        openPicker() {
            this.open = true;
            this.query = '';
            this.highlighted = 0;
            clearTimeout(this.timer);
            config.search('');
            this.$nextTick(() => this.position());
        },
        type(value) {
            this.query = value;
            this.open = true;
            this.highlighted = 0;
            config.select('');
            clearTimeout(this.timer);
            this.timer = setTimeout(() => config.search(this.query), 250);
            this.position();
        },
        choose(material) {
            clearTimeout(this.timer);
            config.select(material.id);
            this.query = '';
            this.open = false;
            this.$refs.input.focus();
        },
        close() { this.open = false; clearTimeout(this.timer); },
        keydown(event) {
            if (event.key === 'Tab') { this.close(); return; }
            if (this.open && ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) { event.stopPropagation(); return; }
            if (!['ArrowDown', 'ArrowUp', 'Enter', 'Escape', 'F2'].includes(event.key)) return;
            event.preventDefault();
            event.stopPropagation();
            if (event.key === 'Escape') { this.close(); return; }
            if (!this.open) { this.openPicker(); return; }
            const matches = this.matches();
            if (event.key === 'Enter') {
                if (matches[this.highlighted]) this.choose(matches[this.highlighted]);
                return;
            }
            if (matches.length) this.highlighted = (this.highlighted + (event.key === 'ArrowUp' ? -1 : 1) + matches.length) % matches.length;
            this.$nextTick(() => this.$refs.list?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }));
        },
        destroy() { clearTimeout(this.timer); },
    };
}
