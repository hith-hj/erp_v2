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
                          'method' => 'PUT', 'class' => 'menu-item-danger']                  (optional)
      $showIdentity  – optional (default true), shows the name/email header block
      $showLabel     – optional (default false), shows the name + caret next to
                       the avatar in the toggle
      $name          – optional, distinguishes several menus on the same page

    The behaviour lives in partials.styles (.user-menu) and partials.scripts
    (any `[data-user-menu]` element on the page).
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
            'class' => 'menu-item-danger',
        ] : null,
    ]));
@endphp

@if ($user !== null)
    <div id="user-menu" data-user-menu="{{ $name ?? 'primary' }}" class="user-menu">
        <button type="button"
                data-user-menu-toggle
                id="user-menu-toggle"
                aria-haspopup="menu"
                aria-expanded="false"
                aria-label="{{ $label ?? 'Account menu' }}"
                class="user-menu-toggle group">
            <span class="user-avatar group-hover:bg-primary/70">{{ $initials }}</span>
            @if ($showLabel ?? false)
                <span class="hidden max-w-40 truncate text-sm font-medium sm:block">{{ $user->name }}</span>
                <i class="bi bi-chevron-down hidden text-xs text-slate-400 sm:block" aria-hidden="true"></i>
            @endif
        </button>

        <div class="user-menu-panel" role="menu">
            @if ($showIdentity ?? true)
                <div class="border-b border-slate-100 px-3.5 py-2.5 dark:border-slate-800">
                    <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                </div>
            @endif

            <div class="py-1">
                @foreach ($items as $item)
                    @if (! empty($item['url']))
                        <a href="{{ $item['url'] }}" role="menuitem" class="menu-item {{ $item['class'] ?? '' }}">
                            <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i> {{ $item['label'] }}
                        </a>
                    @elseif (! empty($item['action']))
                        <form method="POST" action="{{ $item['action'] }}">
                            @csrf
                            @isset($item['method'])
                                @method($item['method'])
                            @endisset
                            <button type="submit" role="menuitem" class="menu-item {{ $item['class'] ?? '' }}">
                                <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i> {{ $item['label'] }}
                            </button>
                        </form>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
@endif