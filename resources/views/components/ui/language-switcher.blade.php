<div x-data="{ open: false }" x-id="['language-panel']" class="relative shrink-0"
     @click.outside="open = false"
     @keydown.escape.stop.prevent="open = false; $refs.trigger.focus()"
     @focusout="if (!$el.contains($event.relatedTarget)) open = false">
    <button type="button" x-ref="trigger" @click="open = !open"
            @keydown.down.prevent="open = true; $nextTick(() => $refs.languages.querySelector('button').focus())"
            :aria-expanded="open" :aria-controls="$id('language-panel')"
            aria-label="{{ __('Language') }}" title="{{ __('Language') }}"
            :class="open ? 'bg-primary/10 text-accent' : 'text-slate-500 dark:text-slate-400'"
            class="grid size-9 place-items-center rounded-lg transition hover:bg-slate-100 hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary dark:hover:bg-slate-800">
        <x-ui.icon name="translate" class="text-lg" />
    </button>

    <div x-show="open" x-cloak :id="$id('language-panel')" x-ref="languages"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 -translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="absolute end-0 z-50 mt-2 w-52 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-800 dark:shadow-black/20">
        <p class="px-3 pb-2 pt-1.5 text-xs font-semibold tracking-wide text-slate-500 dark:text-slate-400">{{ __('Language') }}</p>
        <form method="POST" action="{{ route('locale') }}" class="space-y-1" aria-label="{{ __('Language') }}">
            @csrf
            <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
            @foreach (['en' => ['English', 'EN', 'ltr'], 'ar' => ['العربية', 'ع', 'rtl']] as $locale => [$name, $code, $direction])
                @php($active = app()->getLocale() === $locale)
                <button type="submit" name="locale" value="{{ $locale }}" @if($active) aria-current="true" @endif
                        @class([
                            'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-sm transition focus-visible:outline-2 focus-visible:outline-primary',
                            'bg-primary/10 text-accent' => $active,
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700/60' => !$active,
                        ])>
                    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200" aria-hidden="true">{{ $code }}</span>
                    <span lang="{{ $locale }}" dir="{{ $direction }}" class="font-medium">{{ $name }}</span>
                    @if($active)
                        <x-ui.icon name="check2" class="ms-auto text-base" />
                    @endif
                </button>
            @endforeach
        </form>
    </div>
</div>
