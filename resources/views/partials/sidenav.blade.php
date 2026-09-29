{{--
    Side navigation.

    Expects (provided by `layouts.app`):
      * $brand — ['name', 'icon', 'url']
      * $navGroups — [['label' => ?string, 'items' => [['label','url','icon','routes']]]]

    The shell toggles between label and icon styles through the
    `data-sidebar` attribute on <html> (see partials.styles).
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

<aside id="app-sidebar" class="app-sidebar" aria-label="Side navigation">
    <div class="flex h-14 shrink-0 items-center gap-2 border-b border-slate-200 px-2 dark:border-slate-800">
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary text-white">
            <i class="bi {{ $brand['icon'] }}" aria-hidden="true"></i>
        </span>
        <a href="{{ $brand['url'] }}" class="sidenav-brand-text sidenav-label truncate text-sm font-semibold">
            {{ $brand['name'] }}
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto p-1" aria-label="Primary">
        @foreach ($navGroups as $group)
            @php
                $isDeepChildActive = function($items) use (&$isDeepChildActive, $isActiveNav) {
                    foreach ($items as $item) {
                        if ($isActiveNav($item['routes'] ?? [])) return true;
                        if (!empty($item['items']) && $isDeepChildActive($item['items'])) return true;
                    }
                    return false;
                };
                $hasActiveChild = $isDeepChildActive($group['items'] ?? []);
            @endphp
    
            <!-- Top-Level Group Wrapper -->
            <div x-data="{ isGroupOpen: {{ $hasActiveChild ? 'true' : 'false' }} }" class="mb-5 last:mb-0">
                @if (($group['label'] ?? '') !== '')
                    <button 
                        type="button"
                        @click="isGroupOpen = !isGroupOpen"
                        class="w-full sidenav-group-label mb-1 px-3 flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors duration-150"
                        :aria-expanded="isGroupOpen.toString()"
                    >
                        <span>{{ $group['label'] }}</span>
                        <i class="bi bi-chevron-down transition-transform duration-50 text-[1px]" 
                           :class="isGroupOpen ? 'rotate-180' : 'rotate-0' "></i>
                    </button>
                @endif
    
                <ul x-show="isGroupOpen" x-collapse class="space-y-1" style="display: none;">
                    @foreach ($group['items'] as $item)
                        @include('partials.nav-item', [
                            'item' => $item, 
                            'isActiveNav' => $isActiveNav, 
                            'isDeepChildActive' => $isDeepChildActive,
                            'depth' => 0 // Start depth tracking at zero
                        ])
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>
        

    <div class="shrink-0 border-t border-slate-200 p-1 dark:border-slate-800">
        <button type="button"
                id="sidebar-style-toggle"
                title="Minimize Side-nav"
                class="sidenav-link flex w-full items-center gap-3 rounded-lg px-3 py-1 text-sm font-medium text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
            <i class="bi bi-layout-sidebar w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="sidenav-label truncate" id="sidebar-style-label">Hide</span>
        </button>
    </div>
</aside>