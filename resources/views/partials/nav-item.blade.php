@php
    $hasSubmenu = !empty($item['items']);
    $isActive = $isActiveNav($item['routes'] ?? []);
    
    $isSubmenuActive = $hasSubmenu && $isDeepChildActive($item['items']);
    $isCurrentlyActive = $isActive || $isSubmenuActive;
    
    // Calculate indentation offset based on recursive nesting tier depth (e.g., 12px steps)
    $indentOffset = $depth * 12;
@endphp

<li x-data="{ isSubOpen: {{ $isSubmenuActive ? 'true' : 'false' }} }" class="w-full">
    @if($hasSubmenu)
        <!-- Parent Submenu Trigger Button -->
        <button 
            type="button"
            @click="isSubOpen = !isSubOpen"
            style="padding-left: {{ $indentOffset + 8 }}px; padding-right: {{ $indentOffset + 8 }}px;"
            class="w-full flex items-center justify-between gap-1 rounded-lg py-2 text-sm font-medium transition 
                {{ $isSubmenuActive 
                    ? 'text-slate-900 bg-slate-50/50 dark:text-slate-100 dark:bg-slate-800/30' 
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}"
            :aria-expanded="isSubOpen.toString()"
        >
            <span class="flex items-center gap-1 min-w-0">
                <i class="bi {{ $item['icon'] ?? 'bi-folder' }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
                <span class="sidenav-label truncate text-xs">{{ $item['label'] }}</span>
            </span>
            
            <i class="bi bi-chevron-down text-slate-400 transition-transform duration-400 text-[10px]" 
               :class="isSubOpen ? 'rotate-180' : 'rotate-0' "></i>
        </button>

        <!-- Nested Items Loop Drawer (Recursion) -->
        <ul 
            x-show="isSubOpen" 
            x-collapse 
            class="mt-1 space-y-1 relative" 
            style="display: none;"
        >
            <!-- Vertical guide timeline visual anchor track for deep elements -->
            <div 
                style="left: {{ $indentOffset + 16 }}px;" 
                class="absolute top-0 bottom-0 w-[1px] bg-slate-200 dark:bg-slate-700 ltr:block rtl:hidden"
            ></div>
            <div 
                style="right: {{ $indentOffset + 16 }}px;" 
                class="absolute top-0 bottom-0 w-[1px] bg-slate-200 dark:bg-slate-700 ltr:hidden rtl:block"
            ></div>

            @foreach ($item['items'] as $childItem)
                @include('partials.nav-item', [
                    'item' => $childItem, 
                    'isActiveNav' => $isActiveNav, 
                    'isDeepChildActive' => $isDeepChildActive,
                    'depth' => $depth + 1 // Increment depth structure tier counter
                ])
            @endforeach
        </ul>
    @else
        <!-- Regular Single Item Link -->
        <a href="{{ $item['url'] ?? '#' }}"
           title="{{ $item['label'] }}"
           @if ($isActive) aria-current="page" @endif
           style="padding-left: {{ $indentOffset + 8 }}px; padding-right: {{ $indentOffset + 8 }}px;"
           class="sidenav-link flex items-center gap-1 rounded-lg py-2 text-sm font-medium transition
               {{ $isActive
                   ? 'bg-primary text-white shadow-sm font-semibold'
                   : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}">
            <i class="bi {{ $item['icon'] ?? 'bi-circle' }} w-5 shrink-0 text-center text-base" aria-hidden="true"></i>
            <span class="sidenav-label truncate {{ $depth > 0 ? 'text-xs' : '' }}">{{ $item['label'] }}</span>
        </a>
    @endif
</li>
