@php
    $hasSubmenu = !empty($item['items']);
    $isActive = $isActiveNav($item['routes'] ?? []);
    $isSubmenuActive = $hasSubmenu && $isDeepChildActive($item['items']);

    $indent = $depth * 12 + 8;
@endphp

<li x-data="{ isSubOpen: {{ $isSubmenuActive ? 'true' : 'false' }} }" class="w-full" style="--nav-indent: {{ $indent }}px">
    @if($hasSubmenu)
        {{-- Hide submenu triggers in the rail, where child links stay visible. --}}
        <button
            type="button"
            @click="isSubOpen = !isSubOpen"
            :aria-expanded="isSubOpen.toString()"
            title="{{ __($item['label']) }}"
            class="flex w-full items-center gap-1 rounded-lg px-[var(--nav-indent)] py-2 text-sm font-medium transition
                [html[data-sidebar=icons]_&]:hidden
                {{ $isSubmenuActive
                    ? 'text-slate-900 bg-slate-50/50 dark:text-slate-100 dark:bg-slate-800/30'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
            <i class="bi {{ $item['icon'] ?? 'bi-folder' }} w-5 shrink-0 text-center" aria-hidden="true"></i>
            <span class="truncate text-xs [html[data-sidebar=icons]_&]:hidden">{{ __($item['label']) }}</span>
        </button>

        {{-- Nested links remain directly accessible in the rail. --}}
        <ul
            x-show="isSubOpen || (iconsOnly && !mobileNav)"
            x-collapse
            x-cloak
            class="relative mt-1 space-y-1 [html[data-sidebar=icons]_&]:mt-0">

            @foreach ($item['items'] as $childItem)
                @include('partials.nav-item', [
                    'item' => $childItem, 
                    'isActiveNav' => $isActiveNav, 
                    'isDeepChildActive' => $isDeepChildActive,
                    'depth' => $depth + 1
                ])
            @endforeach
        </ul>
    @else
        {{-- Regular single item link. --}}
        <a href="{{ $item['url'] ?? '#' }}"
           title="{{ __($item['label']) }}"
           aria-label="{{ __($item['label']) }}"
           @if ($isActive) aria-current="page" @endif
           class="flex items-center gap-1 rounded-md px-[var(--nav-indent)] py-2 text-sm font-medium transition [html[data-sidebar=icons]_&]:justify-center [html[data-sidebar=icons]_&]:px-0
               {{ $isActive
                   ? 'bg-primary text-primary-fg shadow-sm font-semibold'
                   : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
            <i class="bi {{ $item['icon'] ?? 'bi-circle' }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="truncate {{ $depth > 0 ? 'text-xs' : '' }} [html[data-sidebar=icons]_&]:hidden">
                {{ __($item['label']) }}
            </span>
        </a>
    @endif
</li>
