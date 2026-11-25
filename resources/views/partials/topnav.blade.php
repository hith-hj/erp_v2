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
    <div class="relative flex h-14 items-center gap-1.5 px-3 sm:gap-2 sm:px-4 @if($context === 'tenant') max-[380px]:h-auto max-[380px]:min-h-14 max-[380px]:flex-wrap max-[380px]:py-1 @endif">
        <button type="button"
                id="nav-toggle"
                x-ref="drawerToggle"
                aria-controls="app-sidebar"
                x-bind:aria-expanded="drawerOpen ? 'true' : 'false'"
                aria-label="{{ __('Open navigation') }}"
                x-on:click="toggleDrawer()"
                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 lg:hidden">
            <i class="bi bi-list text-xl" aria-hidden="true"></i>
        </button>

        {{-- The separator glyph and hover colour both come from theme tokens;
             see partials.styles. --}}
        <nav aria-label="{{ __('Breadcrumb') }}"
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

        @if ($context === 'tenant')
            @php($databaseCaption = $dbChip ? __('Active database: :name', ['name' => $dbChip->name]) : __('No accessible active database'))
            @php($canSwitchDatabase = tenant_can('databases.select') && tenant_can('databases.view'))
            @if ($canSwitchDatabase)
                <a href="{{ route('tenant.operational-databases.index') }}"
                   aria-label="{{ $databaseCaption }}. {{ $dbChip ? __('Switch database') : __('Choose operational database') }}"
                   title="{{ $databaseCaption }}. {{ $dbChip ? __('Switch database') : __('Choose operational database') }}"
                   class="flex min-w-0 shrink-0 max-w-[clamp(5rem,25vw,12rem)] items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 max-[380px]:order-last max-[380px]:w-full max-[380px]:max-w-full">
                    <i class="bi bi-database shrink-0" aria-hidden="true"></i>
                    <bdi class="min-w-0 truncate">{{ $dbChip?->name ?? __('No active database') }}</bdi>
                    <i class="bi bi-chevron-down hidden shrink-0 text-xs sm:inline" aria-hidden="true"></i>
                </a>
            @else
                <span title="{{ $databaseCaption }}" class="flex min-w-0 max-w-[clamp(5rem,25vw,12rem)] items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1.5 text-sm font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-200 max-[380px]:order-last max-[380px]:w-full max-[380px]:max-w-full">
                    <i class="bi bi-database shrink-0" aria-hidden="true"></i>
                    <span class="sr-only">{{ $dbChip ? __('Current operational database') : __('No accessible active database') }} </span>
                    @if ($dbChip)<bdi class="truncate">{{ $dbChip->name }}</bdi>@else<span aria-hidden="true" class="truncate">{{ __('No active database') }}</span>@endif
                </span>
            @endif
        @endif

        {{-- `md:` shows the inline field; below `md` the `search-open` class bound on
             the header (see the `x-bind:class` above) turns it into a
             full-width drawer under the bar via the arbitrary variants below. --}}
        <form id="app-search" role="search" x-on:submit.prevent
              x-on:click.outside="closeSearch()"
              x-on:focusout="if ($event.relatedTarget !== $refs.searchToggle && !$el.contains($event.relatedTarget)) closeSearch()"
              class="relative w-full max-md:hidden md:block md:w-60 [.search-open_&]:max-md:absolute [.search-open_&]:max-md:inset-x-0 [.search-open_&]:max-md:top-full [.search-open_&]:max-md:block [.search-open_&]:max-md:border-b [.search-open_&]:max-md:border-slate-200 [.search-open_&]:max-md:bg-white [.search-open_&]:max-md:px-3 [.search-open_&]:max-md:py-2.5 dark:[.search-open_&]:max-md:border-slate-800 dark:[.search-open_&]:max-md:bg-slate-900">
            <div class="relative">
                <label for="app-search-input" class="sr-only">{{ __('Search pages') }}</label>
                <i class="bi bi-search pointer-events-none absolute inset-y-0 start-0 z-1 flex items-center ps-2.5 text-sm text-slate-400 dark:text-slate-500" aria-hidden="true"></i>
                <input id="app-search-input"
                    x-ref="searchInput"
                    type="search"
                    role="combobox"
                    x-model="searchTerm"
                    x-on:input="openSearch()"
                    x-on:focus="openSearch()"
                    x-on:keydown.down.prevent="moveSearch(1)"
                    x-on:keydown.up.prevent="moveSearch(-1)"
                    x-on:keydown.enter.prevent="goToHit()"
                    x-on:keydown.escape.stop.prevent="dismissSearch()"
                    class="h-8 w-full appearance-none rounded-lg border border-slate-200 bg-slate-100 ps-8 pe-3 text-sm text-slate-700 transition-[border-color,box-shadow,background-color] duration-150 outline-none placeholder:text-slate-400 hover:border-slate-300 focus:border-primary focus:bg-white focus:shadow-[0_0_0_3px_rgb(var(--primary-rgb)/.18)] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-slate-600 dark:focus:bg-slate-800 [&::-webkit-search-cancel-button]:hidden"
                    placeholder="{{ __('Search…') }}"
                    autocomplete="off"
                    aria-autocomplete="list"
                    aria-controls="app-search-results"
                    x-bind:aria-expanded="hasSearchHits"
                    x-bind:aria-activedescendant="hasSearchHits && searchActive >= 0 ? 'app-search-option-' + searchActive : null">
            </div>
            <ul id="app-search-results"
                x-ref="results"
                x-show="hasSearchHits"
                x-cloak
                class="absolute inset-x-0 top-full z-[60] mt-1.5 max-h-80 overflow-y-auto overscroll-contain rounded-lg border border-slate-200 bg-white p-1 shadow-[0_10px_15px_-3px_rgb(0_0_0/.1),0_4px_6px_-4px_rgb(0_0_0/.1)] [.search-open_&]:max-md:inset-x-3 dark:border-slate-800 dark:bg-slate-900"
                role="listbox" aria-label="{{ __('Search results') }}">
                <template x-for="(hit, position) in hits" :key="hit.url">
                    <li data-search-hit
                        role="option"
                        x-bind:id="'app-search-option-' + position"
                        x-bind:aria-selected="searchActive === position"
                        x-on:mousedown.prevent
                        x-on:click="window.location.href = hit.url"
                        x-on:mouseenter="searchActive = position"
                        x-bind:class="searchActive === position
                            ? 'bg-primary/[.12] text-accent'
                            : 'text-slate-700 hover:bg-primary/[.12] hover:text-accent dark:text-slate-200'"
                        class="flex cursor-pointer items-center gap-[.65rem] rounded-md px-[.65rem] py-2 text-sm">
                        <i class="bi text-slate-400" x-bind:class="hit.icon || 'bi-arrow-right'" aria-hidden="true"></i>
                        <span class="font-medium" x-text="hit.label"></span>
                        <span class="ms-auto text-xs text-slate-400" x-text="hit.section || ''"></span>
                    </li>
                </template>

            </ul>
            <p x-show="searchOpen && searchEmpty" x-cloak role="status"
               class="absolute inset-x-0 top-full z-[60] mt-1.5 rounded-lg border border-slate-200 bg-white px-2 py-3 text-center text-sm text-slate-600 shadow-lg dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
                {{ __('No matching pages.') }}
            </p>
        </form>

        <button type="button"
                id="search-toggle"
                x-ref="searchToggle"
                aria-label="{{ __('Open search') }}"
                aria-controls="app-search"
                x-bind:aria-expanded="searchOpen"
                x-on:click.stop="toggleSearch()"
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

        <x-ui.language-switcher />
        @if ($context === 'tenant' && $dbChip && tenant_can('notifications.view'))
            <a href="{{ route('tenant.notifications.index') }}" aria-label="{{ __('Notifications') }}" title="{{ __('Notifications') }}"
                x-data="{ unread: @js($unreadCount ?? null) }"
                x-init="if (unread === null) unread = await loadUnreadNotifications(@js(route('tenant.notifications.unread-count')))"
                x-bind:aria-label="unread ? @js(__('Notifications, :count unread')).replace(':count', unread) : @js(__('Notifications'))"
                class="relative grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                <i class="bi bi-bell text-lg" aria-hidden="true"></i>
                <span x-cloak x-show="unread > 0" x-text="unread > 99 ? '99+' : unread" aria-hidden="true" dir="ltr"
                      class="absolute end-0 top-0 min-w-4 rounded-full bg-primary px-1 text-center text-xs text-primary-fg"></span>
            </a>
        @endif

        {{-- Account drop-down (reusable partial: partials.user-menu). --}}
        @include('partials.user-menu', [
            'user' => $user,
            'initials' => $initials,
            'items' => $userMenuItems ?? null,
            'accountMenuLabel' => __('Account menu'),
        ])
    </div>
</header>
