{{--
    Card surface with an optional header and footer.

      <x-ui.card :title="__('Tenants')" :subtitle="__('Everything on the platform')">
        …
        <x-slot:footer>…</x-slot:footer>
      </x-ui.card>

    `padded="false"` lets a table or a list run edge to edge.
--}}
@props(['title' => null, 'subtitle' => null, 'padded' => true, 'flat' => false, 'bodyClass' => ''])

<section {{ $attributes->class([
    'overflow-hidden rounded-xl bg-white dark:bg-slate-900',
    'shadow-sm ring-1 ring-slate-200 dark:ring-slate-800' => ! $flat,
]) }}>
    @if ($title || $subtitle || isset($header))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800 sm:px-5">
            <div @class(['min-w-0', 'flex flex-wrap items-center gap-1' => request()->routeIs('tenant.*')])>
                @if ($title)
                    <h2 class="text-sm font-semibold">{{ $title }}</h2>
                @endif

                @if ($subtitle)
                    @if (request()->routeIs('tenant.*'))<x-ui.help :text="$subtitle" :label="$title" />@else<p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>@endif
                @endif
            </div>

            @isset($header)
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $header }}</div>
            @endisset
        </header>
    @endif

    @if ($padded)
        <div @class(['px-4 py-4 sm:px-5', $bodyClass])>{{ $slot }}</div>
    @else
        {{ $slot }}
    @endif

    @isset($footer)
        <footer class="border-t border-slate-200 px-4 py-3 dark:border-slate-800 sm:px-5">{{ $footer }}</footer>
    @endisset
</section>
