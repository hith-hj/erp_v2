export default function recordTabs(keys, defaultTab) {
    return {
        active: defaultTab,
        init() {
            const url = new URL(window.location.href);
            let saved;
            try { saved = sessionStorage.getItem(`erp.record-tabs:${url.pathname}`); } catch { /* Storage is optional. */ }
            const selected = url.searchParams.get('section') ?? saved ?? defaultTab;
            this.active = keys.includes(selected) ? selected : defaultTab;
            try { sessionStorage.setItem(`erp.record-tabs:${url.pathname}`, this.active); } catch { /* Storage is optional. */ }
        },
        select(key) {
            if (!keys.includes(key)) return;
            this.active = key;
            const url = new URL(window.location.href);
            url.searchParams.set('section', key);
            window.history.replaceState(null, '', url);
            try { sessionStorage.setItem(`erp.record-tabs:${url.pathname}`, key); } catch { /* Storage is optional. */ }
        },
        move(event, key) {
            const direction = document.documentElement.dir === 'rtl' ? -1 : 1;
            const offset = event.key === 'ArrowRight' ? direction : -direction;
            const index = event.key === 'Home' ? 0 : event.key === 'End' ? keys.length - 1 : (keys.indexOf(key) + offset + keys.length) % keys.length;
            this.select(keys[index]);
            this.$refs[`tab-${keys[index]}`].focus();
        },
        preserveSection(event) {
            const form = event.target;
            if (form.method.toLowerCase() !== 'get') return;
            let input = form.querySelector('input[name="section"]');
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'section';
                form.append(input);
            }
            input.value = this.active;
        },
    };
}
