@props(['sections', 'default' => null])
@php
    $localKeys = array_keys(array_filter($sections, fn ($section) => ! isset($section[2])));
    $default ??= $localKeys[0];
@endphp
<div {{ $attributes->class('ui-record-tabs space-y-4') }} x-data="recordTabs(@js($localKeys), @js($default))" x-on:submit.capture="preserveSection($event)">
    <nav role="tablist" aria-label="{{ __('Record sections') }}" class="ui-section-tabs flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1.5 dark:bg-slate-950 print:hidden">
        @foreach ($sections as $key => [$label, $icon])
            @if (isset($sections[$key][2]))
                <a href="{{ $sections[$key][2] }}" class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium text-slate-500 dark:text-slate-400"><x-ui.icon :name="$icon" />{{ __($label) }}</a>
            @else
            <button type="button" role="tab" id="record-tab-{{ $key }}" aria-controls="record-panel-{{ $key }}" x-ref="tab-{{ $key }}"
                    x-bind:aria-selected="active === @js($key)" x-bind:tabindex="active === @js($key) ? 0 : -1"
                    x-on:click="select(@js($key))"
                    x-on:keydown.arrow-right.prevent="move($event, @js($key))" x-on:keydown.arrow-left.prevent="move($event, @js($key))"
                    x-on:keydown.home.prevent="move($event, @js($key))" x-on:keydown.end.prevent="move($event, @js($key))"
                    x-bind:class="active === @js($key) ? 'bg-white text-accent shadow-sm dark:bg-slate-800' : 'text-slate-500 hover:bg-white/60 dark:text-slate-400 dark:hover:bg-slate-800'"
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition">
                <x-ui.icon :name="$icon" />{{ __($label) }}
            </button>
            @endif
        @endforeach
    </nav>
    {{ $slot }}
</div>
