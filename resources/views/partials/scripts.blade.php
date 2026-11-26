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
    ]) }};
</script>
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('appShell', () => ({
            /* ------------------------------------------------------- state */
            dark: document.documentElement.classList.contains('dark'),
            rtl: document.documentElement.getAttribute('dir') === 'rtl',
            iconsOnly: false,
            navigationLayout: document.documentElement.dataset.navigation === 'top' ? 'top' : 'side',
            sidebarPreview: false,

            drawerOpen: false,
            mobileNav: !window.matchMedia('(min-width: 64rem)').matches,
            menuOpen: false,
            languageOpen: false,

            searchOpen: false,
            searchTerm: '',
            searchActive: -1,

            index: window.__APP_NAV_SEARCH__ || [],

            /* ---------------------------------------------------- lifecycle */
            init() {
                try {
                    this.iconsOnly = localStorage.getItem('erp.sidebar') === 'icons';
                } catch (e) {
                    /* Storage can be unavailable in private contexts. */
                }
                // The drawer is off-canvas below `lg`; close it once the
                // layout becomes permanent so it cannot be left stranded open.
                this._onResize = () => {
                    const focusedInSidebar = this.$refs.sidebar?.contains(document.activeElement);
                    this.mobileNav = !window.matchMedia('(min-width: 64rem)').matches;
                    if (this.mobileNav) {
                        this.endSidebarPreview();
                        if (focusedInSidebar && !this.drawerOpen) this.$refs.drawerToggle.focus();
                    } else if (this.drawerOpen) {
                        this.closeDrawer(false);
                        this.$nextTick(() => this.$refs.sidebar.querySelector('a[href]')?.focus());
                    }
                    this.syncSidebarStyle();
                };

                window.addEventListener('resize', this._onResize);
                this._onThemeStorage = (event) => {
                    if (event.key === 'erp.theme' || event.key === null) {
                        this.dark = event.newValue === 'dark' || (event.newValue === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
                        document.documentElement.classList.toggle('dark', this.dark);
                    }
                };
                window.addEventListener('storage', this._onThemeStorage);
            },

            destroy() {
                window.removeEventListener('resize', this._onResize);
                window.removeEventListener('storage', this._onThemeStorage);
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
                this.setTheme(this.dark ? 'light' : 'dark');
            },

            setTheme(theme) {
                if (!['light', 'dark'].includes(theme)) return;
                this.dark = theme === 'dark';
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
                this.syncSidebarStyle();
                this.pref('erp.sidebar', this.iconsOnly ? 'icons' : 'labels');
            },

            toggleNavigationLayout() {
                this.navigationLayout = this.navigationLayout === 'side' ? 'top' : 'side';
                this.endSidebarPreview();
                document.documentElement.dataset.navigation = this.navigationLayout;
                this.syncSidebarStyle();
                this.pref('erp.navigation', this.navigationLayout);
            },

            syncSidebarStyle() {
                const rail = this.iconsOnly && !this.mobileNav && !this.sidebarPreview && this.navigationLayout === 'side';
                document.documentElement.setAttribute('data-sidebar', rail ? 'icons' : 'labels');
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
                this.syncSidebarStyle();
            },

            /* ------------------------------------------ off-canvas side-nav */
            toggleDrawer() {
                if (this.drawerOpen) return this.closeDrawer();
                this.closeSearch();
                this.closeMenus();
                this.drawerOpen = true;
                document.body.style.overflow = 'hidden';
                this.$nextTick(() => this.$refs.drawerClose.focus());
            },

            closeDrawer(restoreFocus = true) {
                if (!this.drawerOpen) return;
                this.drawerOpen = false;
                document.body.style.overflow = '';
                if (restoreFocus) this.$nextTick(() => this.$refs.drawerToggle.focus());
            },

            keepDrawerFocus(event) {
                if (!this.drawerOpen) return;
                const controls = [...this.$refs.sidebar.querySelectorAll('a[href], button:not(:disabled)')]
                    .filter(control => control.getClientRects().length && getComputedStyle(control).visibility === 'visible');
                const first = controls[0], last = controls.at(-1);
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            },

            /* --------------------------------------------------- user menu */
            toggleMenu() {
                this.menuOpen = ! this.menuOpen;
            },

            closeMenus() {
                this.menuOpen = false;
                this.languageOpen = false;
            },

            async loadUnreadNotifications(url) {
                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    if (response.ok) return (await response.json()).unreadCount;
                } catch (e) {
                    // The inbox link remains available when the count cannot load.
                }
                return null;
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

            get hasSearchHits() {
                return this.searchOpen && this.hits.length > 0;
            },

            openSearch() {
                this.searchActive = -1;
                this.searchOpen = true;
            },

            closeSearch() {
                this.searchOpen = false;
                this.searchActive = -1;
            },

            toggleSearch() {
                if (this.searchOpen) return this.closeSearch();
                this.openSearch();
                this.$nextTick(() => this.$refs.searchInput.focus());
            },

            dismissSearch() {
                this.closeSearch();
                if (this.$refs.searchToggle.getClientRects().length) {
                    this.$refs.searchToggle.focus();
                }
            },

            moveSearch(step) {
                const total = this.hits.length;

                if (total === 0) {
                    return;
                }

                this.searchOpen = true;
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

                if (this.hasSearchHits && hit) {
                    window.location.href = hit.url;
                }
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
