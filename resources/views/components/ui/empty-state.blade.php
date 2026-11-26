{{--
    Placeholder for "there is nothing here (yet)".

      <x-ui.empty-state icon="inbox" :title="__('No materials')">
        <x-slot:action><x-ui.button …>{{ __('Add one') }}</x-ui.button></x-slot:action>
      </x-ui.empty-state>
--}}
@props(['icon' => 'inbox-arrow-down', 'title' => null, 'compact' => false])

<div {{ $attributes->class(['flex flex-col items-center justify-center text-center', $compact ? 'ui-empty-state-compact py-8' : 'py-14']) }}>
    <span class="grid size-11 place-items-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500">
        <x-ui.icon :name="$icon" class="size-5" />
    </span>

    @if ($title)
        <p class="mt-3 text-sm font-medium">{{ $title }}</p>
    @endif

    @if (trim((string) $slot) !== '')
        <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">{{ $slot }}</p>
    @endif

    @isset($action)
        <div class="mt-4">{{ $action }}</div>
    @endisset
</div>
