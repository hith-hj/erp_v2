{{--
    Layout tokens.

    Everything the shell renders is expressed with Tailwind utilities in the
    views themselves; this file only keeps the few values Tailwind cannot
    derive on its own:

      * `--primary-rgb` — theming variable; the tenant layout overrides it
        from the tenant's `primary_color` setting (exposed to Tailwind as the
        `primary` colour by the theme in resources/css/app.css).
      * `--sidebar-offset` — side-nav gutter shared by the nav and the main
        column. Collapses to the icon rail when the nav is minimised and to
        zero on the off-canvas (small screen) layout.
      * `--drawer-w` — width of the off-canvas side-nav below `lg`. Kept
        separate from `--sidebar-offset` because that variable is zeroed on
        small screens to collapse the main column's gutter; sizing the drawer
        from it too would leave the drawer zero-width and invisible.
      * `--drawer-off` — off-canvas offset of the side-nav, mirrored in RTL.
      * `--crumb-sep` — breadcrumb separator glyph, mirrored in RTL.
      * Dark-theme shims — the card/table colour utilities used by page
        content are remapped under `.dark`.
      * RTL shims — physical direction utilities used by page content are
        mirrored when `dir="rtl"`.
--}}
<style>
    :root {
        --primary-rgb: {{ $primary ?? '67 56 202' }};
        --primary-foreground: {{ primary_foreground($primary ?? '67 56 202') }};
        --accent-light: {{ primary_text_color($primary ?? '67 56 202') }};
        --accent-dark: {{ primary_text_color($primary ?? '67 56 202', true) }};
        --sidebar-offset: 16rem;
        --drawer-w: 16rem;
        --shell-footer-h: 3rem;
        --drawer-off: -100%;
        --crumb-sep: "\203A";
    }

    /* Side-nav minimised to its icon rail. `--drawer-w` follows so the
       off-canvas drawer below `lg` collapses to the rail too, instead of
       keeping the full label-mode width. */
    html[data-sidebar="icons"] { --sidebar-offset: 3rem; --drawer-w: 3rem; }

    #app-horizontal-nav { display: none; }
    @media screen and (min-width: 64rem) {
        html[data-navigation="top"] { --sidebar-offset: 0rem; }
        html[data-navigation="top"] #app-sidebar { display: none; }
        html[data-navigation="top"] #app-horizontal-nav { display: block; }
    }

    /* Hover expands over the page while retaining the collapsed rail's gutter. */
    @media (min-width: 1024px) {
        html[data-sidebar-preview="true"] { --sidebar-offset: 3rem; }
        html[data-sidebar-preview="true"] #app-sidebar { width: 16rem; }
    }

    /* Logical direction: mirror the values consumed above. */
    [dir="rtl"] {
        --drawer-off: 100%;
        --crumb-sep: "\2039";
    }

    /* Off-canvas side-nav: the main column takes the full width. */
    @media (max-width: 1023px) {
        :root,
        html[data-sidebar="icons"] { --sidebar-offset: 0rem; }
    }

    /* Alpine hides x-cloak elements as soon as it boots. */
    [x-cloak] { display: none !important; }

    /* ------------------------------------------------------------------ */
    /* Misc helpers                                                        */
    /* ------------------------------------------------------------------ */

    a:focus-visible,
    button:focus-visible,
    input:focus-visible,
    select:focus-visible,
    textarea:focus-visible {
        outline: 2px solid rgb(var(--primary-rgb) / .6);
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
