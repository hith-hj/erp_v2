{{--
    Layout behaviours (plain script — no build step required):

      * theme / direction / side-nav style preferences (restored pre-paint by
        the boot script in the layout head),
      * off-canvas side-nav on small screens,
      * user menu drop-down,
      * top-nav search with a live results list (fed by `window.__APP_NAV_SEARCH__`).
--}}
<script>
    window.__APP_NAV_SEARCH__ = {!! json_encode($searchItems ?? []) !!};
</script>
<script>
    (function () {
        'use strict';

        var root = document.documentElement;

        function pref(key, value) {
            try {
                if (value === undefined) {
                    return localStorage.getItem(key);
                }
                localStorage.setItem(key, value);
            } catch (e) {
                /* storage unavailable (private mode) — keep the session defaults */
            }
            return null;
        }

        /* ---------------------------------------------------------- theme */
        function syncTheme() {
            var dark = root.classList.contains('dark');
            Array.prototype.forEach.call(document.querySelectorAll('[data-toggle="theme"]'), function (button) {
                var icon = button.querySelector('i');
                if (icon) {
                    icon.className = dark ? 'bi bi-sun' : 'bi bi-moon-stars';
                }
                var label = dark ? 'Switch to light theme' : 'Switch to dark theme';
                button.setAttribute('title', label);
                button.setAttribute('aria-label', label);
            });
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-toggle="theme"]'), function (button) {
            button.addEventListener('click', function () {
                root.classList.toggle('dark');
                pref('erp.theme', root.classList.contains('dark') ? 'dark' : 'light');
                syncTheme();
            });
        });

        /* ------------------------------------------------------ direction */
        function syncDirection() {
            var rtl = (root.getAttribute('dir') || 'ltr') === 'rtl';
            Array.prototype.forEach.call(document.querySelectorAll('[data-toggle="direction"]'), function (button) {
                var label = rtl ? 'Switch to left-to-right layout' : 'Switch to right-to-left layout';
                button.setAttribute('title', label);
                button.setAttribute('aria-label', label);
            });
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-toggle="direction"]'), function (button) {
            button.addEventListener('click', function () {
                var rtl = (root.getAttribute('dir') || 'ltr') === 'rtl';
                root.setAttribute('dir', rtl ? 'ltr' : 'rtl');
                pref('erp.dir', rtl ? 'ltr' : 'rtl');
                syncDirection();
            });
        });

        /* -------------------------------------------------- side-nav style */
        var styleToggle = document.getElementById('sidebar-style-toggle');
        var styleLabel = document.getElementById('sidebar-style-label');

        function syncSidebarStyle() {
            var icons = root.getAttribute('data-sidebar') === 'icons';
            if (styleLabel) {
                styleLabel.textContent = icons ? 'Show' : 'Hide';
            }
            if (styleToggle) {
                styleToggle.setAttribute('title', icons ? 'Expand Side-nav' : 'Minimize Side-nav');
            }
        }

        if (styleToggle) {
            styleToggle.addEventListener('click', function () {
                var icons = root.getAttribute('data-sidebar') === 'icons';
                root.setAttribute('data-sidebar', icons ? 'labels' : 'icons');
                pref('erp.sidebar', icons ? 'labels' : 'icons');
                syncSidebarStyle();
            });
        }
        syncSidebarStyle();

        /* --------------------------------------------- off-canvas side-nav */
        var sidebar = document.getElementById('app-sidebar');
        var overlay = document.getElementById('app-overlay');
        var navToggle = document.getElementById('nav-toggle');
        var topnav = document.getElementById('app-topnav');

        function setDrawer(open) {
            if (!sidebar) {
                return;
            }
            sidebar.classList.toggle('is-open', open);
            if (overlay) {
                overlay.classList.toggle('is-open', open);
            }
            if (navToggle) {
                navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            document.body.style.overflow = open && window.innerWidth < 1024 ? 'hidden' : '';
        }

        if (navToggle) {
            navToggle.addEventListener('click', function () {
                setDrawer(!(sidebar && sidebar.classList.contains('is-open')));
            });
        }
        if (overlay) {
            overlay.addEventListener('click', function () {
                setDrawer(false);
            });
        }
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1024) {
                setDrawer(false);
            }
        });

        /* ------------------------------------------------------- user menu */
        // Every `[data-user-menu]` on the page behaves the same, so the drop-down
        // partial can be reused more than once (top-nav, side-nav, …).
        var userMenus = Array.prototype.slice.call(document.querySelectorAll('[data-user-menu]'));

        function setUserMenuOpen(menu, open) {
            menu.classList.toggle('is-open', open);
            var toggle = menu.querySelector('[data-user-menu-toggle]');
            if (toggle) {
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        }

        function closeUserMenus() {
            userMenus.forEach(function (menu) {
                setUserMenuOpen(menu, false);
            });
        }

        userMenus.forEach(function (menu) {
            var toggle = menu.querySelector('[data-user-menu-toggle]');

            if (!toggle) {
                return;
            }

            toggle.addEventListener('click', function (event) {
                event.stopPropagation();
                var open = !menu.classList.contains('is-open');
                closeUserMenus();
                setUserMenuOpen(menu, open);
            });
        });

        /* ---------------------------------------------------------- search */
        var searchForm = document.querySelector('.app-search');
        var searchInput = document.getElementById('app-search-input');
        var searchResults = document.getElementById('app-search-results');
        var searchToggle = document.getElementById('search-toggle');
        var index = window.__APP_NAV_SEARCH__ || [];
        var hits = [];
        var active = -1;

        function closeSearch() {
            if (searchResults) {
                searchResults.classList.remove('is-open');
            }
            if (topnav) {
                topnav.classList.remove('search-open');
            }
            active = -1;
        }

        function setActive(next) {
            if (!searchResults) {
                return;
            }
            var nodes = searchResults.querySelectorAll('.search-hit');
            if (nodes.length === 0) {
                return;
            }
            if (next >= nodes.length) {
                next = 0;
            }
            if (next < 0) {
                next = nodes.length - 1;
            }
            active = next;
            Array.prototype.forEach.call(nodes, function (node, i) {
                node.classList.toggle('is-active', i === active);
            });
            nodes[active].scrollIntoView({block: 'nearest'});
        }

        function renderResults(query) {
            if (!searchResults) {
                return;
            }
            searchResults.innerHTML = '';
            hits = [];
            active = -1;

            var term = query.trim().toLowerCase();
            if (term === '') {
                searchResults.classList.remove('is-open');
                return;
            }

            index.forEach(function (entry) {
                var label = (entry.label || '').toLowerCase();
                var section = (entry.section || '').toLowerCase();
                if (label.indexOf(term) !== -1 || section.indexOf(term) !== -1) {
                    hits.push(entry);
                }
            });

            if (hits.length === 0) {
                var empty = document.createElement('li');
                empty.className = 'search-empty';
                empty.textContent = 'No pages match "' + query.trim() + '".';
                searchResults.appendChild(empty);
            } else {
                hits.slice(0, 8).forEach(function (entry, position) {
                    var row = document.createElement('li');
                    row.className = 'search-hit';
                    row.setAttribute('role', 'option');

                    var icon = document.createElement('i');
                    icon.className = 'bi hit-icon ' + (entry.icon || 'bi-arrow-right');

                    var label = document.createElement('span');
                    label.className = 'hit-label';
                    label.textContent = entry.label;

                    var meta = document.createElement('span');
                    meta.className = 'hit-meta';
                    meta.textContent = entry.section || '';

                    row.appendChild(icon);
                    row.appendChild(label);
                    row.appendChild(meta);
                    row.addEventListener('click', function () {
                        window.location.href = entry.url;
                    });
                    row.addEventListener('mouseenter', function () {
                        setActive(position);
                    });

                    searchResults.appendChild(row);
                });
            }

            searchResults.classList.add('is-open');
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                renderResults(searchInput.value);
            });
            searchInput.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    setActive(active + 1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    setActive(active - 1);
                } else if (event.key === 'Enter') {
                    if (hits.length > 0) {
                        event.preventDefault();
                        window.location.href = hits[Math.max(active, 0)].url;
                    }
                } else if (event.key === 'Escape') {
                    searchInput.value = '';
                    renderResults('');
                    searchInput.blur();
                }
            });
        }

        if (searchForm) {
            searchForm.addEventListener('submit', function (event) {
                event.preventDefault();
            });
        }

        if (searchToggle && topnav) {
            searchToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                var open = topnav.classList.toggle('search-open');
                if (open && searchInput) {
                    searchInput.focus();
                }
            });
        }

        /* ------------------------------------------------- global handlers */
        document.addEventListener('click', function (event) {
            var insideMenu = userMenus.some(function (menu) {
                return menu.contains(event.target);
            });

            if (!insideMenu) {
                closeUserMenus();
            }

            if (searchResults && searchResults.classList.contains('is-open')) {
                var insideSearch = searchForm && searchForm.contains(event.target);
                var insideToggle = searchToggle && searchToggle.contains(event.target);
                if (!insideSearch && !insideToggle) {
                    searchResults.classList.remove('is-open');
                }
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeUserMenus();
                closeSearch();
                setDrawer(false);
            }
        });

        syncTheme();
        syncDirection();
    })();
</script>