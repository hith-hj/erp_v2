{{--
    Reusable account drop-down.

    Renders a toggle showing the user's initials and a menu of links and/or
    form actions. Behaves like a component: include it anywhere with the
    variables below and override the entries as needed.

      $user          – the signed-in user (null-safe: name/email hidden when null)
      $initials      – optional, derived from the user's name/email when missing
      $items         – optional, defaults to Profile / Settings / Log out.
                       Each entry is either
                         ['label' => '…', 'icon' => 'bi-…', 'url' => '…']                  (link)
                         ['label' => '…', 'icon' => 'bi-…', 'action' => '…',                (POST form)
                          'method' => 'PUT', 'danger' => true}                             (optional)
      $showIdentity  – optional (default true), shows the name/email header block
      $showLabel     – optional (default false), shows the name + caret next to
                       the avatar in the toggle
      $name          – optional, distinguishes several menus on the same page

    The behaviour lives in the shared `appShell` Alpine component (see
    partials.scripts); the toggle flips `menuOpen`, which the panel's
    `x-show` reads.
--}}
@php
    $initials = $initials ?? (function (): string {
        $name = trim((string) ($user->name ?? ''));
        $letters = '';

        foreach (array_slice(preg_split('/\s+/', $name) ?: [], 0, 2) as $part) {
            if ($part !== '') {
                $letters .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }

        return $letters !== '' ? $letters : mb_strtoupper(mb_substr((string) ($user->email ?? ''), 0, 2));
    })();

    $items = $items ?? array_values(array_filter([
        isset($profileUrl) ? ['label' => 'Profile', 'icon' => 'bi-person', 'url' => $profileUrl] : null,
        isset($settingsUrl) ? ['label' => 'Settings', 'icon' => 'bi-gear', 'url' => $settingsUrl] : null,
        isset($logoutUrl) ? [
            'label' => 'Log out',
            'icon' => 'bi-box-arrow-right',
            'action' => $logoutUrl,
            'danger' => true,
        ] : null,
    ]));

    // Shared row styling. The neutral and the danger variant set the same
    // properties, so each row picks exactly one of them.
    $menuItemBase = 'flex w-full items-center gap-[.65rem] rounded-md px-3 py-2 text-start text-sm no-underline';

    $menuItemClass = fn (array $item): string => ! empty($item['danger'])
        ? $menuItemBase.' text-red-600 hover:bg-red-600/10 hover:text-red-600'
        : $menuItemBase.' text-slate-700 hover:bg-primary/[.12] hover:text-accent dark:text-slate-300';
@endphp

@if ($user !== null)
    <div id="user-menu" data-user-menu="{{ $name ?? 'primary' }}"
         x-on:click.outside="menuOpen = false"
         x-on:focusout="if (!$el.contains($event.relatedTarget)) menuOpen = false"
         x-on:keydown.escape.stop="if (menuOpen) { menuOpen = false; $refs.accountToggle.focus() }"
         class="relative">
        <button type="button"
                data-user-menu-toggle
                id="user-menu-toggle"
                x-ref="accountToggle"
                aria-controls="user-menu-links"
                x-bind:aria-expanded="menuOpen ? 'true' : 'false'"
                aria-label="{{ $accountMenuLabel ?? __('Account menu') }}"
                x-on:click.stop="toggleMenu()"
                class="group flex h-9 items-center gap-[.4rem] rounded-full transition-colors duration-150">
            <span class="grid h-8 min-w-8 place-items-center rounded-full bg-primary px-[.2rem] text-[.72rem] font-semibold tracking-[.03em] text-primary-fg">{{ $initials }}</span>
            @if ($showLabel ?? false)
                <span class="hidden max-w-40 truncate text-sm font-medium sm:block">{{ $user->name }}</span>
                <i class="bi bi-chevron-down hidden text-xs text-slate-400 sm:block" aria-hidden="true"></i>
            @endif
        </button>

        <div id="user-menu-links" x-show="menuOpen"
             x-cloak
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="transform opacity-0 scale-95"
             x-transition:enter-end="transform opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="transform opacity-100 scale-100"
             x-transition:leave-end="transform opacity-0 scale-95"
             class="absolute end-0 top-[calc(100%+.5rem)] z-[60] min-w-56 rounded-[.625rem] border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-800 dark:bg-slate-900">
            @if ($showIdentity ?? true)
                <div class="border-b border-slate-100 px-3.5 py-2.5 dark:border-slate-800">
                    <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                </div>
            @endif

            <div class="py-1">
                @foreach ($items as $item)
                    @if (! empty($item['items']))
                        <div x-data="{ expanded: false }"
                             x-effect="if (!menuOpen) expanded = false"
                             x-on:keydown.escape="if (expanded) { $event.stopPropagation(); expanded = false; $refs.submenuToggle.focus() }">
                            <button type="button"
                                    x-ref="submenuToggle"
                                    x-bind:aria-expanded="expanded ? 'true' : 'false'"
                                    aria-controls="user-submenu-{{ $loop->index }}"
                                    x-on:click="expanded = !expanded"
                                    class="{{ $menuItemClass($item) }}">
                                <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}</span>
                                <i class="bi bi-chevron-down ms-auto text-xs transition-transform" x-bind:class="{ 'rotate-180': expanded }" aria-hidden="true"></i>
                            </button>
                            <div id="user-submenu-{{ $loop->index }}"
                                 x-show="expanded" x-cloak class="ms-4 border-s border-slate-200 ps-1 dark:border-slate-700">
                                @foreach ($item['items'] as $child)
                                    <a href="{{ $child['url'] }}" class="{{ $menuItemClass($child) }}">
                                        <i class="bi {{ $child['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i> {{ $child['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @elseif (! empty($item['url']))
                        <a href="{{ $item['url'] }}" class="{{ $menuItemClass($item) }}">
                            <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i> {{ $item['label'] }}
                        </a>
                    @elseif (! empty($item['action']))
                        <form method="POST" action="{{ $item['action'] }}">
                            @csrf
                            @isset($item['method'])
                                @method($item['method'])
                            @endisset
                            <button type="submit" class="{{ $menuItemClass($item) }}">
                                <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i> {{ $item['label'] }}
                            </button>
                        </form>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
@endif
