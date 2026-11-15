@props(['text' => null, 'label' => null])
@php($helpId = 'help-'.\Illuminate\Support\Str::ulid())
<span {{ $attributes->class('ui-help inline-flex shrink-0 align-middle') }}>
    <button type="button" popovertarget="{{ $helpId }}" aria-label="{{ __('Information') }}{{ $label ? ': '.$label : '' }}" title="{{ __('Information') }}"
            class="inline-flex size-6 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-accent focus-visible:outline-2 focus-visible:outline-primary dark:text-slate-400 dark:hover:bg-slate-800 print:hidden">
        <x-ui.icon name="info-circle" />
    </button>
    <span popover id="{{ $helpId }}" role="dialog" aria-labelledby="{{ $helpId }}-title"
          class="ui-help-popover fixed inset-0 m-auto w-[min(24rem,calc(100vw-2rem))] max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-4 text-start text-sm font-normal text-slate-700 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
        <span class="mb-2 flex items-center justify-between gap-3">
            <span id="{{ $helpId }}-title" class="font-semibold">{{ $label ?: __('Information') }}</span>
            <button type="button" popovertarget="{{ $helpId }}" popovertargetaction="hide" aria-label="{{ __('Close') }}" class="inline-flex size-7 shrink-0 items-center justify-center rounded hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-primary dark:hover:bg-slate-800"><x-ui.icon name="x-lg" /></button>
        </span>
        <span class="block whitespace-normal break-words leading-relaxed">{{ $text ?? $slot }}</span>
    </span>
</span>
