{{--
    Shared application shell.

    Rendered through `layouts.central` / `layouts.tenant`, which provide:

      * $context    — 'central' | 'tenant'
      * $brand      — ['name', 'icon', 'url']
      * $navGroups  — side-nav definition (label / url / icon / routes)
      * $primary    — primary colour as an "R G B" triplet for --color-primary

    Page sections:

      * title     — browser title (also the default heading + breadcrumb)
      * heading   — page header heading (falls back to `title`)
      * subtitle  — optional line under the heading
      * actions   — page header actions (buttons / links)
      * crumbs    — parent breadcrumb <li> items
      * content   — main body
--}}
@php
    $guard = $context === 'central' ? 'central' : 'tenant';
    $user = auth($guard)->user();

    $profileUrl = route($context.'.profile');
    $settingsUrl = route($context.'.settings');
    $logoutUrl = route($context.'.logout');

    $initials = '';
    if ($user !== null) {
        foreach (array_slice(preg_split('/\s+/', trim((string) $user->name)) ?: [], 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }
        if ($initials === '') {
            $initials = mb_strtoupper(mb_substr((string) $user->email, 0, 2));
        }
    }

    // $searchItems = [];
    // foreach ($navGroups as $group) {
    //     foreach ($group['items'] as $item) {
    //         if(isset($item['items'])){
    //             foreach ($item['items'] as $subItem) {
    //                 $searchItems[] = [
    //                     'label' => $subItem['label'],
    //                     'url' => $subItem['url'],
    //                     'icon' => $subItem['icon'],
    //                     'section' => (string) ($item['label'] ?? $brand['name']),
    //                 ];
    //             }
    //             continue;
    //         }
    //         $searchItems[] = [
    //             'label' => $item['label'],
    //             'url' => $item['url'],
    //             'icon' => $item['icon'],
    //             'section' => (string) ($group['label'] ?? $brand['name']),
    //         ];
    //     }
    // }

    $searchItems = [];
    // Define the recursive flattener
    $flattenNavItems = function (array $items, string $fallbackSection) use (&$flattenNavItems, &$searchItems, $brand) {
        foreach ($items as $item) {
            $hasSubmenu = !empty($item['items']);

            if ($hasSubmenu) {
                // Determine what the parent label context should be for items nested inside this submenu
                // Use the current item's label, or fall back to the section context passed down from above
                $nextSectionContext = (string) ($item['label'] ?? $fallbackSection);

                // Recurse downwards to pluck children out of the nested array
                $flattenNavItems($item['items'], $nextSectionContext);
            } else {
                // It's a terminal link; dump it into the flat search index array
                $searchItems[] = [
                    'label'   => $item['label'] ?? '',
                    'url'     => $item['url'] ?? '#',
                    'icon'    => $item['icon'] ?? 'bi-circle',
                    'section' => $fallbackSection,
                ];
            }
        }
    };
    // Execute the recursive tracking loop against your top-level layout groups
    foreach ($navGroups as $group) {
        $groupFallbackSection = (string) ($group['label'] ?? ($brand['name'] ?? 'General'));
        
        if (!empty($group['items'])) {
            $flattenNavItems($group['items'], $groupFallbackSection);
        }
    }


    $dbChip = $context === 'tenant' ? operationalDatabase() : null;

    // Account drop-down entries. Passed to `partials.user-menu`, which also
    // works standalone with its own defaults.
    $userMenuItems = array_values(array_filter([
        ['label' => 'Profile', 'icon' => 'bi-person', 'url' => $profileUrl],
        ['label' => 'Settings', 'icon' => 'bi-gear', 'url' => $settingsUrl],
        [
            'label' => 'Log out',
            'icon' => 'bi-box-arrow-right',
            'action' => $logoutUrl,
            'danger' => true,
        ],
    ]));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" data-sidebar="labels">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $brand['name'])</title>

    @include('partials.assets')

    {{-- Tailwind (Play CDN) keeps the shell styled with or without a Vite build. --}}
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: 'rgb(var(--color-primary) / <alpha-value>)',
                    },
                },
            },
        };
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    @include('partials.styles')

    {{-- Restore saved preferences before the first paint (no theme flash). --}}
    <script>
        (function () {
            try {
                var root = document.documentElement;
                var theme = localStorage.getItem('erp.theme');
                if (theme === 'dark' || (theme === null && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    root.classList.add('dark');
                }
                var dir = localStorage.getItem('erp.dir');
                if (dir === 'rtl' || dir === 'ltr') {
                    root.setAttribute('dir', dir);
                }
                var sidebar = localStorage.getItem('erp.sidebar');
                if (sidebar === 'icons' || sidebar === 'labels') {
                    root.setAttribute('data-sidebar', sidebar);
                }
            } catch (e) {
                /* storage unavailable — keep the light, LTR, labelled defaults */
            }
        })();
    </script>
</head>
{{-- One Alpine component owns the whole shell; see partials.scripts. --}}
<body x-data="appShell"
      x-on:keydown.escape.window="closeAll()"
      class="min-h-screen bg-slate-100 font-sans text-slate-900 antialiased  dark:bg-slate-950 dark:text-slate-100 ">
    @if ($user !== null)
        {{-- Authenticated shell: side-nav + top-nav + page header + footer. --}}
        <div class="min-h-screen">
            @include('partials.sidenav')

            {{-- Fixed column: its width and its off-canvas slide both read
                 `--sidebar-offset` / `--drawer-off` (partials.styles); the
                 `not(.is-open)` variant keeps the drawer hidden until
                 `appShell.drawerOpen` turns it on below `lg`. --}}
            <div class="ms-[var(--sidebar-offset)] flex min-h-screen min-w-0 flex-col ">
                @include('partials.topnav')

                <main class="flex-1 px-4 pt-6 pb-8 sm:px-6 lg:px-8">
                    <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h1 class="text-xl font-semibold">
                                @hasSection('heading')@yield('heading')@else@yield('title')@endif
                            </h1>

                            @hasSection('subtitle')
                                <p class="mt-1 text-sm text-slate-500">@yield('subtitle')</p>
                            @endif
                        </div>

                        @hasSection('actions')
                            <div class="flex flex-wrap items-center gap-2 text-sm">@yield('actions')</div>
                        @endif
                    </header>

                    @include('partials.flash')

                    @yield('content')
                </main>

                @include('partials.footer')
            </div>

            {{-- Drawer scrim: driven by `appShell.drawerOpen`. --}}
            <div id="app-overlay" aria-hidden="true" x-on:click="closeDrawer()"
                 :class="drawerOpen ? 'opacity-100 pointer-events-auto' : 'opacity-0 pointer-events-none'"
                 class="fixed inset-0 z-[35] bg-slate-900/55 "></div>
        </div>
    @else
        {{-- Guest shell (login): minimal brand bar around the page content. --}}
        <div class="flex min-h-screen flex-col">
            <header class="border-b border-slate-200 bg-white/95 backdrop-blur dark:bg-slate-900/95">
                <div class="mx-auto flex h-14 max-w-5xl items-center gap-2.5 px-4">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary text-white">
                        <i class="bi {{ $brand['icon'] }}" aria-hidden="true"></i>
                    </span>
                    <span class="text-sm font-semibold">{{ $brand['name'] }}</span>

                    <div class="flex-1"></div>

                    <button type="button"
                            x-on:click="toggleTheme()"
                            x-bind:aria-label="themeLabel"
                            x-bind:title="themeLabel"
                            class="grid h-9 w-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        <i class="bi" x-bind:class="themeIcon" aria-hidden="true"></i>
                    </button>
                    <button type="button"
                            x-on:click="toggleDirection()"
                            x-bind:aria-label="directionLabel"
                            x-bind:title="directionLabel"
                            class="grid h-9 w-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                    </button>
                </div>
            </header>

            <main class="flex flex-1 items-center justify-center px-4 py-10">
                <div class="w-full max-w-sm">
                    @hasSection('heading')
                        <h1 class="mb-4 text-center text-lg font-semibold">@yield('heading')</h1>
                    @endif

                    @hasSection('subtitle')
                        <p class="mb-4 text-center text-sm text-slate-500">@yield('subtitle')</p>
                    @endif

                    @include('partials.flash')

                    @yield('content')
                </div>
            </main>

            @include('partials.footer')
        </div>
    @endif
    @include('partials.scripts')
</body>
</html>