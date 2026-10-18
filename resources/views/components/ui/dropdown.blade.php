{{--
    Drop-down panel driven by Alpine.

      <x-ui.dropdown>
          <x-slot:trigger>
              <button type="button" class="…">{{ __('Account') }}</button>
          </x-slot:trigger>

          <x-ui.dropdown.item :href="…">{{ __('Profile') }}</x-ui.dropdown.item>
      </x-ui.dropdown>

    The trigger slot is wrapped so a single click anywhere inside it opens the
    panel — a real `<button>` inside it therefore also works with the keyboard.
    Outside clicks and Escape close it.
--}}
@props(['align' => 'end', 'width' => 'w-56', 'label' => null])

<div x-data="{ open: false }"
     class="relative"
     @click.outside="open = false"
     @keydown.escape.window="open = false">
    <div class="contents" @click="open = !open" :aria-expanded="open">
        @isset($trigger)
            {{ $trigger }}
        @else
            <button type="button"
                    class="grid size-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-200/70 dark:text-slate-400 dark:hover:bg-slate-800"
                    aria-label="{{ $label ?: __('app.common.actions') }}">
                <x-ui.icon name="three-dots-vertical" class="size-4" />
            </button>
        @endisset
    </div>

    <div x-show="open"
         x-cloak
         x-transition
         {{ $attributes->class([
             'absolute z-50 mt-2 overflow-hidden rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700',
             $width,
             'end-0' => $align === 'end',
             'start-0' => $align === 'start',
         ]) }}>
        {{ $slot }}
    </div>
</div>
