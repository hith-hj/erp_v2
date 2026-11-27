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
                    'label'   => __($item['label'] ?? ''),
                    'url'     => $item['url'] ?? '#',
                    'icon'    => $item['icon'] ?? 'bi-circle',
                    'section' => __($fallbackSection),
                ];
            }
        }
    };
    // Execute the recursive tracking loop against your top-level layout groups
    $flattenNavItems($navGroups, $brand['name'] ?? __('General'));


    $dbChip = $context === 'tenant' ? operationalDatabase() : null;
    if ($context === 'tenant' && $user && $dbChip === null) {
        $candidate = $selectedOperationalDatabase ?? tenant()?->defaultOperationalDatabase();
        if ($candidate && \Illuminate\Support\Facades\Gate::forUser($user)->allows('access', $candidate)) {
            $dbChip = $candidate;
        }
    }

    // Account drop-down entries. Passed to `partials.user-menu`, which also
    // works standalone with its own defaults.
    $userMenuItems = array_values(array_filter([
        ['label' => __('Profile'), 'icon' => 'bi-person', 'url' => $profileUrl],
        $context === 'tenant'
            ? ['label' => __('manual.help_center'), 'icon' => 'bi-question-circle', 'items' => array_values(array_filter([
                ['label' => __('manual.title'), 'icon' => 'bi-book', 'url' => route('tenant.user-manual')],
                tenant_can('feedback.view')
                    ? ['label' => __('feedback.title'), 'icon' => 'bi-chat-left-text', 'url' => route('tenant.feedback.index')]
                    : null,
            ]))]
            : null,
        $context === 'central' || tenant_can('settings.view')
            ? ['label' => __('Settings'), 'icon' => 'bi-gear', 'url' => $settingsUrl]
            : null,
        [
            'label' => __('Log out'),
            'icon' => 'bi-box-arrow-right',
            'action' => $logoutUrl,
            'danger' => true,
        ],
    ]));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-sidebar="labels">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $brand['name'])</title>

    @include('partials.assets')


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
                var sidebar = localStorage.getItem('erp.sidebar');
                root.dataset.navigation = localStorage.getItem('erp.navigation') === 'top' ? 'top' : 'side';
                if (sidebar === 'icons' && root.dataset.navigation !== 'top' && window.matchMedia('(min-width: 64rem)').matches) {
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
            <a href="#workspace-content" x-bind:inert="drawerOpen"
               class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-fg">{{ __('Skip to content') }}</a>
            @include('partials.sidenav')

            {{-- Fixed column: its width and its off-canvas slide both read
                 `--sidebar-offset` / `--drawer-off` (partials.styles); the
                 `not(.is-open)` variant keeps the drawer hidden until
                 `appShell.drawerOpen` turns it on below `lg`. --}}
            <div class="app-content-column ms-[var(--sidebar-offset)] flex min-h-screen min-w-0 flex-col"
                 x-bind:inert="drawerOpen">
                @include('partials.topnav')
                @include('partials.horizontal-nav')

                <main id="workspace-content" tabindex="-1" class="{{ $context === 'tenant' ? 'tenant-workspace' : '' }} flex-1 min-w-0 px-4 pt-6 pb-8 sm:px-6 lg:px-8">
                    <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            @php
                                $pageSubtitle = trim(strip_tags($__env->yieldContent('subtitle')));
                                $subtitleIsHelp = $context === 'tenant' && preg_match('/[.。؟]$/u', $pageSubtitle) === 1 && ! str_contains($__env->yieldContent('subtitle'), '<');
                            @endphp
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h1 class="text-xl font-semibold">
                                @hasSection('heading')
                                    @yield('heading')
                                @else 
                                    @yield('title')
                                @endif
                            </h1>
                                @if ($subtitleIsHelp)<x-ui.help :text="$pageSubtitle" />@endif
                                @yield('heading-meta')
                            </div>

                            @hasSection('subtitle')
                                @unless ($subtitleIsHelp)
                                <p class="mt-1 text-sm text-slate-500">@yield('subtitle')</p>
                                @endunless
                            @endif
                        </div>

                        @hasSection('actions')
                            <div data-page-actions class="flex flex-wrap items-center gap-2 text-sm">@yield('actions')</div>
                        @endif
                    </header>

                    @if ($context === 'tenant')
                        @include('partials.print-context')
                    @endif
                    <div class="print:hidden">@include('partials.flash')</div>

                    @yield('content')
                </main>

                @if ($context === 'tenant' && $user) @include('partials.support-menu') @endif
                @include('partials.footer')
            </div>

            {{-- Drawer scrim: driven by `appShell.drawerOpen`. --}}
            <div id="app-overlay" aria-hidden="true" x-on:click="closeDrawer()"
                 :class="drawerOpen ? 'opacity-100 pointer-events-auto' : 'opacity-0 pointer-events-none'"
                 class="fixed inset-0 z-35 bg-slate-900/55 lg:hidden"></div>
        </div>
    @else
        {{-- Guest shell (login): minimal brand bar around the page content. --}}
        <div class="flex min-h-screen flex-col">
            <header class="border-b border-slate-200 bg-white/95 backdrop-blur dark:bg-slate-900/95">
                <div class="mx-auto flex h-14 max-w-5xl items-center gap-2.5 px-4">
                    <x-company-logo class="size-9" />
                    <span class="text-sm font-semibold">{{ $brand['name'] }}</span>

                    <div class="flex-1"></div>
                    <x-ui.language-switcher />

                    <button type="button"
                            x-on:click="toggleTheme()"
                            x-bind:aria-label="themeLabel"
                            x-bind:title="themeLabel"
                            class="grid h-9 w-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        <i class="bi" x-bind:class="themeIcon" aria-hidden="true"></i>
                    </button>
                </div>
            </header>

            <main class="flex flex-1 items-center justify-center px-4 py-10">
                <div class="w-full max-w-sm">
                    <div class="mb-5 flex justify-center"><x-company-logo full class="size-32" /></div>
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
    @if ($user !== null && $context === 'tenant' && ($dbChip ?? null) && tenant_can('notes.view'))
        @include('partials.personal-notes-modal')
    @endif
    <x-ui.confirmation />
</body>
</html>
