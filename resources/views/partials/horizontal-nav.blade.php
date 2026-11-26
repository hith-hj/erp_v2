@php
    $horizontalActive = fn (array $routes): bool => collect($routes)->contains(fn ($pattern) => \Illuminate\Support\Str::is($pattern, request()->route()?->getName() ?? ''));
    $horizontalChildActive = function (array $items) use (&$horizontalChildActive, $horizontalActive): bool {
        foreach ($items as $item) {
            if ($horizontalActive($item['routes'] ?? []) || $horizontalChildActive($item['items'] ?? [])) return true;
        }
        return false;
    };
@endphp
<nav id="app-horizontal-nav" aria-label="{{ __('Primary navigation') }}" x-data="{ iconsOnly: false }"
     class="border-b border-slate-200 bg-white px-4 py-2 dark:border-slate-800 dark:bg-slate-900 print:hidden">
    <ul class="flex flex-wrap items-center gap-2">
        @foreach($navGroups as $group)
            @if(isset($group['url']) || isset($group['route']))
                <li><a href="{{ $group['url'] ?? route($group['route']) }}" class="block rounded-lg px-3 py-2 text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800">{{ __($group['label']) }}</a></li>
            @else
                <li class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false; $refs.trigger.focus()">
                    <button type="button" x-ref="trigger" @click="open = !open" :aria-expanded="open" :class="open ? 'ring-1 ring-primary/30 bg-primary/10' : ''"
                            class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800 {{ $horizontalChildActive($group['items'] ?? []) ? 'bg-primary/10 text-accent' : '' }}">
                        {{ __($group['label'] ?? 'Navigation') }}<i class="bi bi-chevron-down text-xs transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
                    </button>
                    <ul x-show="open" x-cloak class="absolute start-0 top-full z-40 mt-2 max-h-[65vh] w-72 overflow-y-auto rounded-xl border border-slate-200 border-t-2 border-t-primary/40 bg-slate-50 p-2 shadow-xl dark:border-slate-700 dark:border-t-primary/40 dark:bg-slate-950">
                        @foreach($group['items'] ?? [] as $item)
                            @include('partials.nav-item', ['item' => $item, 'isActiveNav' => $horizontalActive, 'isDeepChildActive' => $horizontalChildActive, 'depth' => 0])
                        @endforeach
                    </ul>
                </li>
            @endif
        @endforeach
    </ul>
</nav>
