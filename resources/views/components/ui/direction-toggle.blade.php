{{--
    Writing-direction toggle (LTR ⇄ RTL).

    The direction follows the locale by default (`config/ui.php`), so a visitor
    who picks Arabic gets RTL without touching this. The toggle stores an
    explicit override that wins over the locale-derived default until the
    language is changed again (see `resources/js/app.js`).
--}}
<button type="button"
        @click="toggleDirection()"
        :title="direction === 'rtl' ? '{{ __('app.direction.ltr') }}' : '{{ __('app.direction.rtl') }}'"
        :aria-label="direction === 'rtl' ? '{{ __('app.direction.ltr') }}' : '{{ __('app.direction.rtl') }}'"
        {{ $attributes->class('grid size-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-200/70 dark:text-slate-400 dark:hover:bg-slate-800') }}>
    <x-ui.icon name="arrow-left-right" class="size-4" />
</button>
