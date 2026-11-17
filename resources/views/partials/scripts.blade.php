{{--
    Shell behaviour, as a single Alpine component.

    `x-data="appShell"` (see `layouts.app`) owns every piece of shell state:

      * theme / direction / side-nav style preferences, persisted in
        localStorage and re-applied before the first paint by the boot script
        in the layout head,
      * the off-canvas side-nav and its scrim,
      * the account drop-down,
      * the top-nav search, fed by `window.__APP_NAV_SEARCH__`.

    Rendering is done declaratively (`x-bind:class`, `x-show`, `x-for`), so
    there is no imperative DOM patching left to drift out of sync with the
    markup.
--}}
<script>
    window.__APP_NAV_SEARCH__ = {{ Illuminate\Support\Js::from($searchItems ?? []) }};
    window.__APP_LABELS__ = {{ Illuminate\Support\Js::from([
        'light' => __('Switch to light theme'), 'dark' => __('Switch to dark theme'),
        'ltr' => __('Switch to left-to-right layout'), 'rtl' => __('Switch to right-to-left layout'),
        'show' => __('Show'), 'hide' => __('Hide'),
        'expand' => __('Expand Side-nav'), 'minimize' => __('Minimize Side-nav'),
        'noMatches' => __('No matching pages.'),
    ]) }};
</script>
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('appShell', () => ({
            /* ------------------------------------------------------- state */
            dark: document.documentElement.classList.contains('dark'),
            rtl: document.documentElement.getAttribute('dir') === 'rtl',
            iconsOnly: document.documentElement.getAttribute('data-sidebar') === 'icons',
            sidebarPreview: false,

            drawerOpen: false,
            menuOpen: false,
            languageOpen: false,

            searchOpen: false,
            searchTerm: '',
            searchActive: -1,

            index: window.__APP_NAV_SEARCH__ || [],

            /* ---------------------------------------------------- lifecycle */
            init() {
                // The drawer is off-canvas below `lg`; close it once the
                // layout becomes permanent so it cannot be left stranded open.
                this._onResize = () => {
                    if (window.innerWidth >= 1024) {
                        this.closeDrawer();
                    } else {
                        this.endSidebarPreview();
                    }
                };

                window.addEventListener('resize', this._onResize);
            },

            destroy() {
                window.removeEventListener('resize', this._onResize);
                this.endSidebarPreview();
                document.body.style.overflow = '';
            },

            pref(key, value) {
                try {
                    localStorage.setItem(key, value);
                } catch (e) {
                    /* storage unavailable (private mode) — session default only */
                }
            },

            /* ---------------------------------------------------- theme */
            get themeLabel() {
                return this.dark ? window.__APP_LABELS__.light : window.__APP_LABELS__.dark;
            },

            get themeIcon() {
                return this.dark ? 'bi bi-sun' : 'bi bi-moon-stars';
            },

            toggleTheme() {
                this.dark = ! this.dark;
                document.documentElement.classList.toggle('dark', this.dark);
                this.pref('erp.theme', this.dark ? 'dark' : 'light');
            },

            /* ------------------------------------------------- direction */
            get directionLabel() {
                return this.rtl ? window.__APP_LABELS__.ltr : window.__APP_LABELS__.rtl;
            },

            toggleDirection() {
                this.rtl = ! this.rtl;
                document.documentElement.setAttribute('dir', this.rtl ? 'rtl' : 'ltr');
                this.pref('erp.dir', this.rtl ? 'rtl' : 'ltr');
            },
            /* --------------------------------------------- side-nav style */
            get sidebarStyleLabel() {
                return this.iconsOnly ? window.__APP_LABELS__.show : window.__APP_LABELS__.hide;
            },

            get sidebarStyleTitle() {
                return this.iconsOnly ? window.__APP_LABELS__.expand : window.__APP_LABELS__.minimize;
            },

            toggleSidebarStyle() {
                this.iconsOnly = ! this.iconsOnly;
                this.endSidebarPreview();
                document.documentElement.setAttribute('data-sidebar', this.iconsOnly ? 'icons' : 'labels');
                this.pref('erp.sidebar', this.iconsOnly ? 'icons' : 'labels');
            },

            previewSidebar(event) {
                if (!this.iconsOnly || window.innerWidth < 1024 || event.pointerType !== 'mouse') return;
                this.sidebarPreview = true;
                document.documentElement.setAttribute('data-sidebar-preview', 'true');
                document.documentElement.setAttribute('data-sidebar', 'labels');
            },

            endSidebarPreview() {
                if (!this.sidebarPreview) return;
                this.sidebarPreview = false;
                document.documentElement.removeAttribute('data-sidebar-preview');
                document.documentElement.setAttribute('data-sidebar', this.iconsOnly ? 'icons' : 'labels');
            },

            /* ------------------------------------------ off-canvas side-nav */
            toggleDrawer() {
                this.drawerOpen = ! this.drawerOpen;
                document.body.style.overflow = this.drawerOpen && window.innerWidth < 1024 ? 'hidden' : '';
            },

            closeDrawer() {
                this.drawerOpen = false;
                document.body.style.overflow = '';
            },

            /* --------------------------------------------------- user menu */
            toggleMenu() {
                this.menuOpen = ! this.menuOpen;
            },

            closeMenus() {
                this.menuOpen = false;
                this.languageOpen = false;
            },

            /* ------------------------------------------------------ search */
            get hits() {
                const term = this.searchTerm.trim().toLowerCase();

                if (term === '') {
                    return [];
                }

                return this.index
                    .filter((entry) => {
                        const label = (entry.label || '').toLowerCase();
                        const section = (entry.section || '').toLowerCase();

                        return label.includes(term) || section.includes(term);
                    })
                    .slice(0, 8);
            },

            get searchEmpty() {
                return this.searchTerm.trim() !== '' && this.hits.length === 0;
            },

            get resultsVisible() {
                return this.searchOpen && this.searchTerm.trim() !== '';
            },

            openSearch() {
                this.searchActive = -1;
                this.searchOpen = true;
            },

            closeSearch() {
                this.searchOpen = false;
                this.searchActive = -1;
            },

            moveSearch(step) {
                const total = this.hits.length;

                if (total === 0) {
                    return;
                }

                const next = this.searchActive + step;

                this.searchActive = next >= total ? 0 : (next < 0 ? total - 1 : next);

                this.$nextTick(() => {
                    this.$refs.results
                        ?.querySelectorAll('[data-search-hit]')[this.searchActive]
                        ?.scrollIntoView({ block: 'nearest' });
                });
            },

            goToHit() {
                const hit = this.hits[Math.max(this.searchActive, 0)];

                if (hit) {
                    window.location.href = hit.url;
                }
            },

            clearSearch() {
                this.searchTerm = '';
                this.searchOpen = false;
                this.searchActive = -1;
            },

            /* ------------------------------------------------ global escape */
            closeAll() {
                this.closeDrawer();
                this.closeMenus();
                this.closeSearch();
            },
        }));
    });
</script>
