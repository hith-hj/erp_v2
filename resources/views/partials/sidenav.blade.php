{{--
    Side navigation.

    Expects (provided by `layouts.app`):
      * $brand — ['name', 'icon', 'url']
      * $navGroups — [['label' => ?string, 'items' => [['label','url','icon','routes']]]]

    A group `label` renders as a small text divider that doubles as the group
    toggle. Groups without a label render no divider at all.

    The shell toggles between label and icon styles through the
    `data-sidebar` attribute on <html>, which only changes `--sidebar-offset`
    (see partials.styles). In the collapsed rail every divider is removed and
    only the item icons remain, so a long nav stays short; groups are pinned
    open there, since there is no room for a collapse control.
    `appShell.drawerOpen` (partials.scripts) slides the drawer in below `lg`.
--}}
@php
    $isActiveNav = function (array $routes): bool {
        $current = request()->route()?->getName();

        if ($current === null) {
            return false;
        }

        foreach ($routes as $pattern) {
            if (\Illuminate\Support\Str::is($pattern, $current)) {
                return true;
            }
        }

        return false;
    };
@endphp

<aside id="app-sidebar" x-ref="sidebar" x-bind:class="drawerOpen ? 'is-open' : ''"
       x-bind:inert="mobileNav && !drawerOpen"
       x-bind:role="drawerOpen ? 'dialog' : null" x-bind:aria-modal="drawerOpen ? 'true' : null"
       x-on:keydown.tab="keepDrawerFocus($event)"
       x-on:pointerenter="previewSidebar($event)" x-on:pointerleave="endSidebarPreview()"
       class="fixed inset-y-0 start-0 z-40 flex w-[var(--sidebar-offset)] flex-col overflow-hidden border-e border-slate-200 bg-white transition-transform duration-200 ease-out motion-reduce:transition-none max-lg:w-[var(--drawer-w)] max-lg:[&:not(.is-open)]:invisible max-lg:[&:not(.is-open)]:translate-x-[var(--drawer-off)] dark:border-slate-800 dark:bg-slate-900"
       aria-label="{{ __('Side navigation') }}">
    {{-- Brand mark: the icon is the only element that survives in the rail. --}}
    <div class="flex h-14 shrink-0 items-center gap-2 border-b border-slate-200 px-1 dark:border-slate-800">
        <button type="button" x-ref="drawerClose" x-on:click="closeDrawer()" aria-label="{{ __('Close navigation') }}"
                class="grid size-9 shrink-0 place-items-center rounded-md text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 lg:hidden">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
        <a href="{{ $brand['url'] }}"
           title="{{ $brand['name'] }}"
           aria-label="{{ $brand['name'] }}"
           class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary text-primary-fg [html[data-sidebar=icons]_&]:mx-auto">
            <i class="bi {{ $brand['icon'] }}" aria-hidden="true"></i>
        </a>
        <a href="{{ $brand['url'] }}" class="truncate text-sm font-semibold [html[data-sidebar=icons]_&]:hidden">
            {{ $brand['name'] }}
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto p-1 pb-6" aria-label="{{ __('Primary navigation') }}">
        @foreach ($navGroups as $group)
            @if (isset($group['url']) || isset($group['route']))
                <ul class="mb-2 space-y-1">
                    @include('partials.nav-item', ['item' => $group, 'isActiveNav' => $isActiveNav, 'isDeepChildActive' => fn () => false, 'depth' => 0])
                </ul>
                @continue
            @endif
            @php
                $isDeepChildActive = function($items) use (&$isDeepChildActive, $isActiveNav) {
                    foreach ($items as $item) {
                        if ($isActiveNav($item['routes'] ?? [])) return true;
                        if (!empty($item['items']) && $isDeepChildActive($item['items'])) return true;
                    }
                    return false;
                };
                $hasActiveChild = $isDeepChildActive($group['items'] ?? []);

                $hasGroupLabel = ($group['label'] ?? '') !== '';
            @endphp

            <!-- Top-Level Group Wrapper -->
            <div x-data="{ isGroupOpen: true }"
                 class="mb-4 last:mb-0 [html[data-sidebar=icons]_&]:mb-1.5">
                {{-- The group label is a small text divider. It is hidden
                     entirely in the rail so only item icons remain, and the
                     tighter margin stops the collapsed groups drifting apart.
                     In expanded mode it still toggles the group. --}}
                @if ($hasGroupLabel)
                    <button
                        type="button"
                        x-on:click="isGroupOpen = ! isGroupOpen"
                        :aria-expanded="isGroupOpen.toString()"
                        title="{{ __($group['label']) }}"
                        class="mb-1 flex w-full items-center gap-2 px-2 [html[data-sidebar=icons]_&]:hidden">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-300">
                            {{ __($group['label']) }}
                        </span>
                        <span aria-hidden="true" class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                    </button>
                @endif
    
                {{-- Always rendered: in the rail the group is pinned open, since collapsing
                     it would hide the icons that the rail depends on. --}}
                <ul x-show="isGroupOpen || (iconsOnly && !mobileNav)"
                    x-collapse
                    x-cloak
                    class="space-y-1">
                    @foreach ($group['items'] as $item)
                        @include('partials.nav-item', [
                            'item' => $item,
                            'isActiveNav' => $isActiveNav,
                            'isDeepChildActive' => $isDeepChildActive,
                            'depth' => 0
                        ])
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>
        

    <div class="hidden h-[var(--shell-footer-h)] shrink-0 border-t border-slate-200 dark:border-slate-800 lg:block">
        <button type="button"
                id="sidebar-style-toggle"
                x-on:click="toggleSidebarStyle()"
                x-bind:title="sidebarStyleTitle"
                x-bind:aria-label="sidebarStyleTitle"
                class="flex h-full w-full items-center gap-1 px-3 text-sm font-medium text-slate-500 transition hover:bg-slate-100 [html[data-sidebar=icons]_&]:justify-center [html[data-sidebar=icons]_&]:px-0 dark:text-slate-400 dark:hover:bg-slate-800">
            <i class="bi bi-layout-sidebar w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="truncate [html[data-sidebar=icons]_&]:hidden" id="sidebar-style-label" x-text="sidebarStyleLabel">{{ __('Hide') }}</span>
        </button>
    </div>
</aside>
