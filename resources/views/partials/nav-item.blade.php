@php
    $hasSubmenu = !empty($item['items']);
    $isActive = $isActiveNav($item['routes'] ?? []);
    $isSubmenuActive = $hasSubmenu && $isDeepChildActive($item['items']);

    // Indentation for nested tiers (12px steps). Emitted as a utility rather
    // than an inline style, so the icon-rail override below can actually win.
    $indent = $depth * 12 + 8;
    $indentClass = 'ps-['.$indent.'px] pe-['.$indent.'px]';
@endphp

<li x-data="{ isSubOpen: {{ $isSubmenuActive ? 'true' : 'false' }} }" class="w-full">
    @if($hasSubmenu)
        {{-- Parent submenu trigger. Icon and chevron both stay visible in the rail
             so the item still reads as a menu rather than a plain link. --}}
        <button
            type="button"
            @click="isSubOpen = !isSubOpen"
            :aria-expanded="isSubOpen.toString()"
            title="{{ $item['label'] }}"
            class="flex w-full items-center gap-1 rounded-lg py-2 text-sm font-medium transition {{ $indentClass }}
                [html[data-sidebar=icons]_&]:justify-center [html[data-sidebar=icons]_&]:px-0
                {{ $isSubmenuActive
                    ? 'text-slate-900 bg-slate-50/50 dark:text-slate-100 dark:bg-slate-800/30'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
            <i class="bi {{ $item['icon'] ?? 'bi-folder' }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="truncate text-xs [html[data-sidebar=icons]_&]:hidden">{{ $item['label'] }}</span>
            <i class="bi bi-chevron-down ms-auto shrink-0 text-slate-400 transition-transform duration-200 [html[data-sidebar=icons]_&]:hidden"
               :class="isSubOpen ? 'rotate-180' : 'rotate-0'"></i>
        </button>

            {{-- Nested items (recursive). The guide line is dropped in the rail, where
             there is no room for it. --}}
        <ul
            x-show="isSubOpen || iconsOnly"
            x-collapse
            x-cloak
            class="relative mt-1 space-y-1">
            <div
                aria-hidden="true"
                class="absolute inset-y-0 start-[{{ $indent + 8 }}px] w-px bg-slate-200 [html[data-sidebar=icons]_&]:hidden dark:bg-slate-700"></div>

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
           title="{{ $item['label'] }}"
           @if ($isActive) aria-current="page" @endif
           class="flex items-center gap-1 rounded-lg py-2 text-sm font-medium transition {{ $indentClass }} [html[data-sidebar=icons]_&]:justify-center [html[data-sidebar=icons]_&]:px-0
               {{ $isActive
                   ? 'bg-primary text-white shadow-sm font-semibold'
                   : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
            <i class="bi {{ $item['icon'] ?? 'bi-circle' }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="truncate {{ $depth > 0 ? 'text-xs' : '' }} [html[data-sidebar=icons]_&]:hidden">{{ $item['label'] }}</span>
        </a>
    @endif
</li>
