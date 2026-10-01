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
<header id="app-topnav"
        x-bind:class="searchOpen ? 'search-open' : ''"
        class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:bg-slate-900/95">
    <div class="relative flex h-14 items-center gap-1.5 px-3 sm:gap-2 sm:px-4">
        <button type="button"
                id="nav-toggle"
                aria-controls="app-sidebar"
                x-bind:aria-expanded="drawerOpen ? 'true' : 'false'"
                aria-label="Toggle navigation"
                x-on:click="toggleDrawer()"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 lg:hidden">
            <i class="bi bi-list text-xl" aria-hidden="true"></i>
        </button>

        {{-- The separator glyph and hover colour both come from theme tokens;
             see partials.styles. --}}
        <nav aria-label="Breadcrumb"
             class="hidden max-w-[min(55vw,32rem)] overflow-hidden sm:block [&_a]:text-slate-500 [&_a]:no-underline hover:[&_a]:text-primary [&_li]:flex [&_li]:min-w-0 [&_li]:items-center [&_li]:whitespace-nowrap [&_li+li]:before:me-1.5 [&_li+li]:before:text-slate-400 [&_li+li]:before:content-[var(--crumb-sep)]">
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

        {{-- `md:` shows the inline field; below `md` the `search-open` class bound on
             the header (see the `x-bind:class` above) turns it into a
             full-width drawer under the bar via the arbitrary variants below. --}}
        <form id="app-search" role="search" x-on:submit.prevent
              x-on:click.outside="closeSearch()"
              class="relative hidden w-full md:block md:w-60 [.search-open_&]:max-md:absolute [.search-open_&]:max-md:inset-x-0 [.search-open_&]:max-md:top-full [.search-open_&]:max-md:block [.search-open_&]:max-md:border-b [.search-open_&]:max-md:border-slate-200 [.search-open_&]:max-md:bg-white [.search-open_&]:max-md:px-3 [.search-open_&]:max-md:py-2 dark:[.search-open_&]:max-md:border-slate-800 dark:[.search-open_&]:max-md:bg-slate-900">
            <label for="app-search-input" class="sr-only">Search pages</label>
            <i class="bi bi-search pointer-events-none absolute top-1/2 -translate-y-1/2 left-2 z-1 text-sm text-slate-400" aria-hidden="true"></i>
            <input id="app-search-input"
                   type="search"
                   x-model="searchTerm"
                   x-on:input="openSearch()"
                   x-on:focus="openSearch()"
                   x-on:keydown.down.prevent="moveSearch(1)"
                   x-on:keydown.up.prevent="moveSearch(-1)"
                   x-on:keydown.enter.prevent="goToHit()"
                   x-on:keydown.escape="clearSearch()"
                   class="h-[2.375rem] w-full rounded-[.625rem] border border-slate-200 bg-slate-100 text-sm text-inherit outline-none transition-[border-color,box-shadow] duration-150 placeholder:text-slate-400 focus:border-primary focus:shadow-[0_0_0_3px_rgb(var(--color-primary)/.18)] dark:border-slate-800 dark:bg-slate-800"
                   placeholder="Search…"
                   autocomplete="off"
                   aria-label="Search pages"
                   aria-controls="app-search-results">
            <ul id="app-search-results"
                x-ref="results"
                x-show="resultsVisible"
                x-cloak
                class="absolute inset-x-0 top-[calc(100%+.4rem)] z-[60] max-h-80 overflow-y-auto rounded-[.625rem] border border-slate-200 bg-white p-1 shadow-[0_10px_15px_-3px_rgb(0_0_0/.1),0_4px_6px_-4px_rgb(0_0_0/.1)] [.search-open_&]:max-md:inset-x-3 dark:border-slate-800 dark:bg-slate-900"
                role="listbox" aria-label="Search results">
                <template x-for="(hit, position) in hits" :key="hit.url">
                    <li data-search-hit
                        role="option"
                        x-on:click="window.location.href = hit.url"
                        x-on:mouseenter="searchActive = position"
                        x-bind:class="searchActive === position
                            ? 'bg-primary/[.12] text-primary'
                            : 'text-slate-700 hover:bg-primary/[.12] hover:text-primary dark:text-slate-200'"
                        class="flex cursor-pointer items-center gap-[.65rem] rounded-md px-[.65rem] py-2 text-sm">
                        <i class="bi text-slate-400" x-bind:class="hit.icon || 'bi-arrow-right'" aria-hidden="true"></i>
                        <span class="font-medium" x-text="hit.label"></span>
                        <span class="ms-auto text-[.7rem] text-slate-400" x-text="hit.section || ''"></span>
                    </li>
                </template>

                <li x-show="searchEmpty"
                    class="px-2 py-[.65rem] text-center text-[.8rem] text-slate-400"
                    x-text="'No pages match &quot;' + searchTerm.trim() + '&quot;.'"></li>
            </ul>
        </form>

        <button type="button"
                id="search-toggle"
                aria-label="Open search"
                x-on:click.stop="searchOpen = ! searchOpen"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg 
                text-slate-500 transition hover:bg-primary/70 dark:text-slate-400 md:hidden">
            <i class="bi bi-search" aria-hidden="true"></i>
        </button>

        <button type="button"
                x-on:click="toggleTheme()"
                x-bind:aria-label="themeLabel"
                x-bind:title="themeLabel"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg
                 text-slate-500 transition hover:bg-primary/70 dark:text-slate-400 ">
                <i class="bi " x-bind:class="themeIcon" aria-hidden="true"></i>
        </button>

        {{-- <button type="button"
                data-toggle="direction"
                aria-label="Switch to right-to-left layout"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg 
                text-slate-500 transition hover:bg-primary/70 dark:text-slate-400">
            <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        </button> --}}

        <!-- Language Dropdown Wrapper (state lives in the shared appShell component) -->
        <div 
        x-on:click.outside="languageOpen = false"
        class="relative inline-block text-left"
        >
        
        <!-- Trigger Button -->
            <button 
                type="button" 
                x-on:click="languageOpen = ! languageOpen"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg
                 text-slate-500 transition hover:bg-primary/70 dark:text-slate-400 "
                id="menu-button" 
                x-bind:aria-expanded="languageOpen ? 'true' : 'false'"
                aria-haspopup="true"
            >
                <i class="bi bi-translate" aria-hidden="true"></i>
            </button>

            <div 
                x-show="languageOpen"
                x-cloak
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="transform opacity-0 scale-95"
                x-transition:enter-end="transform opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="transform opacity-100 scale-100"
                x-transition:leave-end="transform opacity-0 scale-95"
                class="absolute z-10 mt-2 w-fit origin-top-right rounded-md bg-white shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none ltr:right-0 rtl:left-0 dark:bg-gray-800 dark:ring-gray-700" 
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
                    Arabic
                </a> 

                <!-- Regular Item -->
                <a 
                    href="#" 
                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 ltr:text-left rtl:text-right dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white" 
                    role="menuitem" 
                    tabindex="-1"
                >
                    English
                </a> 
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