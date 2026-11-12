{{--
    Modal dialog (Alpine, no plugin).

      <x-ui.modal name="create-tenant" :title="__('New tenant')" trigger-label="New tenant" trigger-icon="plus-lg">
          <form …>…</form>
          <x-slot:footer>…</x-slot:footer>
      </x-ui.modal>

    The panel listens for the `open-<name>` browser event as well, so any other
    control on the page can raise it: `@click="$dispatch('open-create-tenant')"`.
    Escape and the backdrop close it; the dialog itself is marked up for
    assistive tech (`role="dialog"`, `aria-modal`).
--}}
@props([
    'name' => 'dialog',
    'title' => null,
    'subtitle' => null,
    'triggerLabel' => null,
    'triggerIcon' => null,
    'triggerVariant' => 'primary',
    'width' => 'sm:max-w-lg',
    'initiallyOpen' => false,
])

<div x-data="{ open: @js((bool) $initiallyOpen) }"
     x-init="$watch('open', value => value ? $refs.dialog.showModal() : $refs.dialog.close()); if (open) $nextTick(() => $refs.dialog.showModal())"
     x-on:open-{{ $name }}.window="open = true"
     {{ $attributes->only('class')->merge(['class' => 'contents']) }}>
    @if ($triggerLabel !== null || $triggerIcon !== null)
        <x-ui.button :variant="$triggerVariant" :icon="$triggerIcon" @click="open = true">
            {{ $triggerLabel }}
        </x-ui.button>
    @endif

    @if (isset($trigger))
        <span class="contents" @click="open = true">{{ $trigger }}</span>
    @endif

    <dialog x-ref="dialog"
         @close="open = false"
         class="fixed inset-0 m-0 h-full max-h-none w-full max-w-none items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm open:flex sm:items-center"
         role="dialog"
         aria-modal="true"
         aria-label="{{ $title ?? $name }}"
         @click.self="open = false">
        <div x-show="open"
             x-transition:enter="transition duration-150 ease-out"
             x-transition:enter-start="translate-y-2 opacity-0 sm:scale-95"
             x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
             x-transition:leave="transition duration-100 ease-in"
             x-transition:leave-start="translate-y-0 opacity-100 sm:scale-100"
             x-transition:leave-end="translate-y-2 opacity-0 sm:scale-95"
             class="{{ $width }} w-full rounded-xl bg-white text-slate-900 shadow-xl dark:bg-slate-900 dark:text-slate-100 dark:ring-1 dark:ring-slate-700">
            @if ($title || $subtitle)
                <header class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div class="min-w-0">
                        @if ($title)
                            <h2 class="text-sm font-semibold">{{ $title }}</h2>
                        @endif

                        @if ($subtitle)
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
                        @endif
                    </div>

                    <button type="button" @click="open = false"
                            class="-m-1 shrink-0 rounded-lg p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800"
                            aria-label="{{ __('app.common.close') }}">
                        <x-ui.icon name="x-lg" class="size-4" />
                    </button>
                </header>
            @endif

            <div class="px-5 py-4">{{ $slot }}</div>

            @isset($footer)
                <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    {{ $footer }}
                </footer>
            @endisset
        </div>
    </dialog>
</div>
