{{--
    Top navigation.

    Expects (provided by `layouts.app`):
      * $brand — ['url' => home], $user, $initials
      * $profileUrl, $settingsUrl, $logoutUrl
      * $dbChip — currently selected operational database (tenant) or null

    Left: breadcrumbs (pages may add parent crumbs through the `crumbs`
    section). Right: search with a live results list, theme / direction
    toggles and the profile drop-down whose toggle shows the user's initials.
--}}
<header id="app-topnav" class="app-topnav sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:bg-slate-900/95">
    <div class="relative flex h-14 items-center gap-1.5 px-3 sm:gap-2 sm:px-4">
        <button type="button"
                id="nav-toggle"
                aria-controls="app-sidebar"
                aria-expanded="false"
                aria-label="Toggle navigation"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 lg:hidden">
            <i class="bi bi-list text-xl" aria-hidden="true"></i>
        </button>

        <nav aria-label="Breadcrumb" class="app-crumbs hidden sm:block">
            <ol class="flex items-center gap-1.5 text-sm">
                <li>
                    <a href="{{ $brand['url'] }}" class="flex items-center gap-1.5">
                        <i class="bi bi-house-door" aria-hidden="true"></i>
                        <span class="hidden md:inline">Home</span>
                    </a>
                </li>
                @yield('crumbs')
                <li aria-current="page" class="truncate font-medium">@yield('title', $brand['name'])</li>
            </ol>
        </nav>

        <div class="flex-1"></div>

        <form class="app-search" role="search" onsubmit="return false;">
            <label for="app-search-input" class="sr-only">Search pages</label>
            <i class="bi bi-search search-icon" aria-hidden="true"></i>
            <input id="app-search-input"
                   type="search"
                   class="search-input"
                   placeholder="Search…"
                   autocomplete="off"
                   aria-label="Search pages"
                   aria-controls="app-search-results">
            <ul id="app-search-results" class="search-results" role="listbox" aria-label="Search results"></ul>
        </form>

        <button type="button"
                id="search-toggle"
                aria-label="Open search"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 md:hidden">
            <i class="bi bi-search" aria-hidden="true"></i>
        </button>

        <button type="button"
                data-toggle="theme"
                aria-label="Switch to dark theme"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
            <i class="bi bi-moon-stars" aria-hidden="true"></i>
        </button>

        <button type="button"
                data-toggle="direction"
                aria-label="Switch to right-to-left layout"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
            <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        </button>

        <!-- Dropdown Wrapper Component with Alpine.js State -->
        <div 
        x-data="{ isLanguageMenuOpen: false }" 
        @click.outside="isLanguageMenuOpen = false"
        @keydown.escape.window="isLanguageMenuOpen = false"
        class="relative inline-block text-left"
        >
        
        <!-- Trigger Button -->
            <button 
                type="button" 
                @click="isLanguageMenuOpen = !isLanguageMenuOpen"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                id="menu-button" 
                :aria-expanded="isLanguageMenuOpen.toString()" 
                @click.outside="isLanguageMenuOpen = false"
                aria-haspopup="true"
            >
                <i class="bi bi-globe" aria-hidden="true"></i>
            </button>

            <div 
                x-show="isLanguageMenuOpen"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="transform opacity-0 scale-95"
                x-transition:enter-end="transform opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="transform opacity-100 scale-100"
                x-transition:leave-end="transform opacity-0 scale-95"
                class="absolute z-10 mt-2 w-56 origin-top-right rounded-md bg-white shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none ltr:right-0 rtl:left-0 dark:bg-gray-800 dark:ring-gray-700" 
                role="menu" 
                aria-orientation="vertical" 
                aria-labelledby="menu-button" 
                tabindex="-1"
                style="display: none;" 
            >
                <div class="py-1" role="none">
                
                <!-- Regular Item -->
                <a 
                    href="#" 
                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 ltr:text-left rtl:text-right dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white" 
                    role="menuitem" 
                    tabindex="-1"
                >
                    Account settings
                </a>           
                
                <!-- Divider -->
                <div class="my-1 border-t border-gray-100 dark:border-gray-700"></div>

                <!-- Action / Danger Item -->
                <button 
                    type="submit" 
                    class="block w-full px-4 py-2 text-sm text-red-600 hover:bg-red-50 hover:text-red-700 ltr:text-left rtl:text-right dark:text-red-400 dark:hover:bg-red-950/30" 
                    role="menuitem" 
                    tabindex="-1"
                >
                    Sign out
                </button>
                
                </div>
            </div>
        </div>


        {{-- Account drop-down (reusable partial: partials.user-menu). --}}
        @include('partials.user-menu', [
            'user' => $user,
            'initials' => $initials,
            'items' => $userMenuItems ?? null,
        ])
    </div>
</header>