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
             class="hidden max-w-[min(55vw,32rem)] overflow-hidden sm:block [&_a]:text-slate-500 [&_a]:no-underline hover:[&_a]:text-accent [&_li]:flex [&_li]:min-w-0 [&_li]:items-center [&_li]:whitespace-nowrap [&_li+li]:before:me-1.5 [&_li+li]:before:text-slate-400 [&_li+li]:before:content-[var(--crumb-sep)]">
            <ol class="flex items-center gap-1.5 text-sm">
                <li>
                    <a href="{{ $brand['url'] }}" class="flex items-center gap-1.5">
                        <i class="bi bi-house-door" aria-hidden="true"></i>
                        <span class="hidden md:inline">{{ __('Home') }}</span>
                    </a>
                </li>
                @yield('crumbs')
                <li aria-current="page" class="truncate font-medium">@yield('heading', $brand['name'])</li>
            </ol>
        </nav>

        <div class="flex-1"></div>

        {{-- `md:` shows the inline field; below `md` the `search-open` class bound on
             the header (see the `x-bind:class` above) turns it into a
             full-width drawer under the bar via the arbitrary variants below. --}}
        <form id="app-search" role="search" x-on:submit.prevent
              x-on:click.outside="closeSearch()"
              class="relative w-full max-md:hidden md:block md:w-60 [.search-open_&]:max-md:absolute [.search-open_&]:max-md:inset-x-0 [.search-open_&]:max-md:top-full [.search-open_&]:max-md:block [.search-open_&]:max-md:border-b [.search-open_&]:max-md:border-slate-200 [.search-open_&]:max-md:bg-white [.search-open_&]:max-md:px-3 [.search-open_&]:max-md:py-2.5 dark:[.search-open_&]:max-md:border-slate-800 dark:[.search-open_&]:max-md:bg-slate-900">
            <div class="relative">
                <label for="app-search-input" class="sr-only">{{ __('Search pages') }}</label>
                <i class="bi bi-search pointer-events-none absolute inset-y-0 start-0 z-1 flex items-center ps-2.5 text-sm text-slate-400 dark:text-slate-500" aria-hidden="true"></i>
                <input id="app-search-input"
                    type="search"
                    x-model="searchTerm"
                    x-on:input="openSearch()"
                    x-on:focus="openSearch()"
                    x-on:keydown.down.prevent="moveSearch(1)"
                    x-on:keydown.up.prevent="moveSearch(-1)"
                    x-on:keydown.enter.prevent="goToHit()"
                    x-on:keydown.escape="clearSearch()"
                    class="h-8 w-full appearance-none rounded-lg border border-slate-200 bg-slate-100 ps-8 pe-3 text-sm text-slate-700 transition-[border-color,box-shadow,background-color] duration-150 outline-none placeholder:text-slate-400 hover:border-slate-300 focus:border-primary focus:bg-white focus:shadow-[0_0_0_3px_rgb(var(--primary-rgb)/.18)] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-slate-600 dark:focus:bg-slate-800 [&::-webkit-search-cancel-button]:hidden"
                    placeholder="{{ __('Search…') }}"
                    autocomplete="off"
                    aria-label="Search pages"
                    aria-controls="app-search-results">
            </div>
            <ul id="app-search-results"
                x-ref="results"
                x-show="resultsVisible"
                x-cloak
                class="absolute inset-x-0 top-full z-[60] mt-1.5 max-h-80 overflow-y-auto overscroll-contain rounded-lg border border-slate-200 bg-white p-1 shadow-[0_10px_15px_-3px_rgb(0_0_0/.1),0_4px_6px_-4px_rgb(0_0_0/.1)] [.search-open_&]:max-md:inset-x-3 dark:border-slate-800 dark:bg-slate-900"
                role="listbox" aria-label="Search results">
                <template x-for="(hit, position) in hits" :key="hit.url">
                    <li data-search-hit
                        role="option"
                        x-on:click="window.location.href = hit.url"
                        x-on:mouseenter="searchActive = position"
                        x-bind:class="searchActive === position
                            ? 'bg-primary/[.12] text-accent'
                            : 'text-slate-700 hover:bg-primary/[.12] hover:text-accent dark:text-slate-200'"
                        class="flex cursor-pointer items-center gap-[.65rem] rounded-md px-[.65rem] py-2 text-sm">
                        <i class="bi text-slate-400" x-bind:class="hit.icon || 'bi-arrow-right'" aria-hidden="true"></i>
                        <span class="font-medium" x-text="hit.label"></span>
                        <span class="ms-auto text-[.7rem] text-slate-400" x-text="hit.section || ''"></span>
                    </li>
                </template>

                <li x-show="searchEmpty"
                    class="px-2 py-[.65rem] text-center text-[.8rem] text-slate-400"
                    x-text="window.__APP_LABELS__.noMatches"></li>
            </ul>
        </form>

        <button type="button"
                id="search-toggle"
                aria-label="Open search"
                x-on:click.stop="searchOpen = ! searchOpen"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg 
                text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 md:hidden">
            <i class="bi bi-search" aria-hidden="true"></i>
        </button>

        <button type="button"
                x-on:click="toggleTheme()"
                x-bind:aria-label="themeLabel"
                x-bind:title="themeLabel"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg
                 text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 ">
                <i class="bi " x-bind:class="themeIcon" aria-hidden="true"></i>
        </button>

        {{-- <button type="button"
                data-toggle="direction"
                aria-label="Switch to right-to-left layout"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg 
                text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
            <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        </button> --}}

        <x-ui.language-switcher />

        {{-- Account drop-down (reusable partial: partials.user-menu). --}}
        @include('partials.user-menu', [
            'user' => $user,
            'initials' => $initials,
            'items' => $userMenuItems ?? null,
        ])
    </div>
</header>
