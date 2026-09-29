{{--
    Layout styles.

    Deliberately inline so the shell renders identically with or without a
    Vite build (mirrors the guard used by `partials.assets` for assets):

      * `--color-primary` — theming variable; the tenant layout overrides it
        from the tenant's `primary_color` setting.
      * Shell geometry — side-nav (labels / icons / off-canvas), overlay,
        user menu, search.
      * Dark-theme shims — the card/table colour utilities used by page
        content are remapped under `.dark`.
      * RTL shims — physical direction utilities used by page content are
        mirrored when `dir="rtl"`.
--}}
<style>
    :root {
        --color-primary: {{ $primary ?? '67 56 202' }};
        --surface: #ffffff;
        --surface-2: #f8fafc;
        --field: #f1f5f9;
        --border: #e2e8f0;
        --muted: #64748b;
        --sidebar-width: 12rem;
        --sidebar-icons-width: 4.75rem;
    }

    html.dark {
        --surface: #0f172a;
        --surface-2: #1e293b;
        --field: #1e293b;
        --border: #1e293b;
        --muted: #94a3b8;
    }

    /* ------------------------------------------------------------------ */
    /* Shell geometry                                                      */
    /* ------------------------------------------------------------------ */

    .app-sidebar {
        position: fixed;
        inset-block: 0;
        inset-inline-start: 0;
        z-index: 40;
        display: flex;
        width: var(--sidebar-width);
        flex-direction: column;
        overflow: hidden;
        background: var(--surface);
        border-inline-end: 1px solid var(--border);
        transition: width .2s ease, transform .25s ease;
    }

    .shell-main {
        display: flex;
        min-height: 100vh;
        min-width: 0;
        flex-direction: column;
        margin-inline-start: var(--sidebar-width);
        transition: margin-inline-start .2s ease;
    }

    html[data-sidebar="icons"] .app-sidebar { width: var(--sidebar-icons-width); }
    html[data-sidebar="icons"] .shell-main { margin-inline-start: var(--sidebar-icons-width); }

    html[data-sidebar="icons"] .sidenav-label,
    html[data-sidebar="icons"] .sidenav-group-label,
    html[data-sidebar="icons"] .sidenav-brand-text { display: none; }

    html[data-sidebar="icons"] .sidenav-link {
        justify-content: center;
        padding-inline: 0;
    }

    .shell-overlay {
        position: fixed;
        inset: 0;
        z-index: 35;
        background: rgb(15 23 42 / .55);
        opacity: 0;
        pointer-events: none;
        transition: opacity .2s ease;
    }

    .shell-overlay.is-open { opacity: 1; pointer-events: auto; }

    @media (max-width: 1023px) {
        .app-sidebar { transform: translateX(-100%); }
        [dir="rtl"] .app-sidebar { transform: translateX(100%); }
        .app-sidebar.is-open { transform: translateX(0); }

        .shell-main,
        html[data-sidebar="icons"] .shell-main { margin-inline-start: 0; }
    }

    /* ------------------------------------------------------------------ */
    /* Breadcrumbs                                                         */
    /* ------------------------------------------------------------------ */

    .app-crumbs {
        max-width: min(55vw, 32rem);
        overflow: hidden;
    }

    .app-crumbs li {
        display: flex;
        align-items: center;
        min-width: 0;
        white-space: nowrap;
    }

    .app-crumbs li + li::before {
        content: "\203A" / "";
        margin-inline-end: .375rem;
        color: rgb(148 163 184);
    }

    [dir="rtl"] .app-crumbs li + li::before { content: "\2039" / ""; }

    .app-crumbs a {
        color: var(--muted);
        text-decoration: none;
    }

    .app-crumbs a:hover { color: rgb(var(--color-primary)); }

    /* ------------------------------------------------------------------ */
    /* Search                                                              */
    /* ------------------------------------------------------------------ */

    .app-search { position: relative; display: none; }

    @media (min-width: 768px) {
        .app-search { display: block; width: 15rem; }
    }

    @media (max-width: 767px) {
        .app-topnav.search-open .app-search {
            position: absolute;
            inset-inline: 0;
            top: 100%;
            display: block;
            padding: .5rem .75rem;
            background: var(--surface);
            border-bottom: 1px solid var(--border);
        }

        .app-topnav.search-open .search-results { inset-inline: .75rem; }
    }

    .search-icon {
        position: absolute;
        inset-inline-start: .7rem;
        top: 50%;
        z-index: 1;
        color: rgb(148 163 184);
        font-size: .875rem;
        transform: translateY(-50%);
        pointer-events: none;
    }

    .search-input {
        height: 2.375rem;
        width: 100%;
        border: 1px solid var(--border);
        border-radius: .625rem;
        background: var(--field);
        color: inherit;
        font-size: .875rem;
        outline: none;
        padding-inline: 2.1rem .75rem;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .search-input::placeholder { color: rgb(148 163 184); }

    .search-input:focus {
        border-color: rgb(var(--color-primary));
        box-shadow: 0 0 0 3px rgb(var(--color-primary) / .18);
    }

    .search-results {
        position: absolute;
        inset-inline: 0;
        top: calc(100% + .4rem);
        z-index: 60;
        display: none;
        max-height: 20rem;
        margin: 0;
        padding: .25rem;
        overflow-y: auto;
        list-style: none;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: .625rem;
        box-shadow: 0 10px 15px -3px rgb(0 0 0 / .1), 0 4px 6px -4px rgb(0 0 0 / .1);
    }

    .search-results.is-open { display: block; }

    .search-hit {
        display: flex;
        align-items: center;
        gap: .65rem;
        padding: .5rem .65rem;
        border-radius: .375rem;
        color: rgb(51 65 85);
        font-size: .875rem;
        cursor: pointer;
    }

    html.dark .search-hit { color: rgb(226 232 240); }

    .search-hit .hit-icon { color: rgb(148 163 184); }

    .search-hit .hit-label { font-weight: 500; }

    .search-hit .hit-meta {
        margin-inline-start: auto;
        color: rgb(148 163 184);
        font-size: .7rem;
    }

    .search-hit.is-active,
    .search-hit:hover {
        background: rgb(var(--color-primary) / .12);
        color: rgb(var(--color-primary));
    }

    .search-empty {
        padding: .65rem .5rem;
        color: rgb(148 163 184);
        font-size: .8rem;
        text-align: center;
    }

    /* ------------------------------------------------------------------ */
    /* User menu                                                           */
    /* ------------------------------------------------------------------ */

    .user-menu { position: relative; }

    .user-menu-toggle {
        display: flex;
        align-items: center;
        gap: .4rem;
        height: 2.25rem;
        border-radius: 9999px;
        padding-inline: .35rem;
        transition: background-color .15s ease;
    }

    .user-menu-toggle:hover { background: rgb(241 245 249); }
    html.dark .user-menu-toggle:hover { background: rgb(30 41 59); }

    .user-avatar {
        display: grid;
        place-items: center;
        min-width: 2rem;
        height: 2rem;
        border-radius: 9999px;
        background: rgb(var(--color-primary));
        color: #fff;
        font-size: .72rem;
        font-weight: 600;
        letter-spacing: .03em;
        padding-inline: .2rem;
    }

    .user-menu-panel {
        position: absolute;
        inset-inline-end: 0;
        top: calc(100% + .5rem);
        z-index: 60;
        display: none;
        min-width: 14rem;
        padding: .25rem;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: .625rem;
        box-shadow: 0 10px 15px -3px rgb(0 0 0 / .1), 0 4px 6px -4px rgb(0 0 0 / .1);
    }

    .user-menu.is-open .user-menu-panel { display: block; }

    .menu-item {
        display: flex;
        align-items: center;
        gap: .65rem;
        width: 100%;
        border-radius: .375rem;
        color: rgb(51 65 85);
        font-size: .875rem;
        text-align: start;
        text-decoration: none;
        padding: .5rem .75rem;
    }

    html.dark .menu-item { color: rgb(203 213 225); }

    .menu-item:hover {
        background: rgb(var(--color-primary) / .12);
        color: rgb(var(--color-primary));
    }

    .menu-item-danger { color: rgb(220 38 38); }

    .menu-item-danger:hover {
        background: rgb(220 38 38 / .1);
        color: rgb(220 38 38);
    }

    /* ------------------------------------------------------------------ */
    /* Misc helpers                                                        */
    /* ------------------------------------------------------------------ */

    a:focus-visible,
    button:focus-visible,
    input:focus-visible,
    select:focus-visible,
    textarea:focus-visible {
        outline: 2px solid rgb(var(--color-primary) / .6);
        outline-offset: 2px;
    }

    /* Dark-theme shim: remap the light card/table palette used by page content. */
    html.dark .bg-white,
    html.dark .hover\:bg-white:hover { background-color: #0f172a; }

    html.dark .bg-slate-50,
    html.dark .hover\:bg-slate-50:hover { background-color: #1e293b; }

    html.dark .border-slate-100,
    html.dark .border-slate-200,
    html.dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]) { border-color: #1e293b; }

    html.dark .border-slate-300,
    html.dark .divide-slate-200 > :not([hidden]) ~ :not([hidden]) { border-color: #334155; }

    html.dark .text-slate-600,
    html.dark .text-slate-700,
    html.dark .text-slate-800,
    html.dark .text-slate-900 { color: rgb(226 232 240); }

    html.dark .text-slate-500 { color: rgb(148 163 184); }

    /* RTL shim: mirror the physical direction utilities used by page content. */
    [dir="rtl"] .text-left { text-align: right; }
    [dir="rtl"] .text-right { text-align: left; }
    [dir="rtl"] .ml-1 { margin-left: 0; margin-right: .25rem; }
    [dir="rtl"] .ml-2 { margin-left: 0; margin-right: .5rem; }
    [dir="rtl"] .pl-5 { padding-left: 0; padding-right: 1.25rem; }
</style>