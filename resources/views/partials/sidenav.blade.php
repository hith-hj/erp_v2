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
    <div class="flex h-14 shrink-0 items-center gap-2.5 border-b border-slate-200 px-4 dark:border-slate-800">
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary text-white">
            <i class="bi {{ $brand['icon'] }}" aria-hidden="true"></i>
        </span>
        <a href="{{ $brand['url'] }}" class="sidenav-brand-text sidenav-label truncate text-sm font-semibold">
            {{ $brand['name'] }}
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Primary">
        @foreach ($navGroups as $group)
            <div class="mb-5 last:mb-0">
                @if (($group['label'] ?? '') !== '')
                    <p class="sidenav-group-label mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        {{ $group['label'] }}
                    </p>
                @endif

                <ul class="space-y-1">
                    @foreach ($group['items'] as $item)
                        @php($active = $isActiveNav($item['routes'] ?? []))
                        <li>
                            <a href="{{ $item['url'] }}"
                               title="{{ $item['label'] }}"
                               @if ($active) aria-current="page" @endif
                               class="sidenav-link flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition
                                   {{ $active
                                       ? 'bg-primary text-white shadow-sm'
                                       : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
                                <i class="bi {{ $item['icon'] }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
                                <span class="sidenav-label truncate">{{ $item['label'] }}</span>
                            </a>
                        </li>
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