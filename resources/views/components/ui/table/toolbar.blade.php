@props(['searchLabel' => null, 'resetUrl' => null, 'embedded' => false, 'activeFilters' => [], 'searchLimit' => 255, 'pageSize' => null])
@php
    $pageSize ??= !$embedded;
    if ($embedded && $pageSize && request()->filled('search') && $activeFilters === []) {
        $activeFilters = [__('Search').' · '.request('search')];
    }
@endphp
<form method="GET" @if(isset($advanced)) x-data="{ expanded: false }" x-id="['table-filters']"
          x-on:keydown.escape="if (expanded) { $event.stopPropagation(); expanded = false; $refs.filterToggle.focus() }" @endif
      @class([
          'ui-toolbar grid items-end gap-3 p-4 sm:grid-cols-2 lg:flex lg:flex-wrap',
          'rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800' => !$embedded,
          'ui-toolbar-embedded' => $embedded,
      ])>
    @foreach (request()->only(['sort', 'direction']) as $key => $value)
        @if (is_scalar($value))
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach
    {{ $leading ?? '' }}
    <div class="ui-toolbar-search">
        <x-ui.input type="search" name="search"
                    :aria-label="$searchLabel ?? __('Search')"
                    :placeholder="$searchLabel ?? __('Search')"
                    :maxlength="$searchLimit" autocomplete="off" :value="request('search')" />
    </div>
    {{ $slot }}
    @if($pageSize)
        <div class="ui-toolbar-filter">
            <label for="per_page" class="whitespace-nowrap text-xs text-slate-600 dark:text-slate-400">{{ __('Rows per page') }}</label>
            <x-ui.select name="per_page" :selected="request('per_page', 25)" :options="[15 => 15, 25 => 25, 50 => 50, 100 => 100]" />
        </div>
    @endif
    <x-ui.button type="submit" variant="secondary">{{ $embedded ? __('Search') : __('Filter') }}</x-ui.button>
    @isset($advanced)
        <button type="button" x-ref="filterToggle" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded" x-bind:aria-controls="$id('table-filters')"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-300 px-2.5 text-sm font-medium dark:border-slate-700">
            <x-ui.icon name="funnel" />
            {{ __('Filters') }}
        </button>
        <div x-show="expanded" x-cloak x-bind:id="$id('table-filters')" class="grid w-full basis-full grid-cols-2 gap-2 border-t border-slate-200 pt-2 dark:border-slate-800 lg:grid-cols-3 xl:grid-cols-6">
            {{ $advanced }}
            <div class="col-start-[-2] flex items-end justify-end">
                <x-ui.button type="submit" variant="primary">{{ __('Apply filters') }}</x-ui.button>
            </div>
        </div>
    @endisset
    @if($embedded && count($activeFilters))
        <div class="flex w-full basis-full flex-wrap items-center gap-1.5">
            @foreach ($activeFilters as $filter)
                <x-ui.badge tone="neutral"><bdi class="wrap-anywhere">{{ $filter }}</bdi></x-ui.badge>
            @endforeach
            <a class="rounded-md px-2 py-1 text-sm text-accent underline" href="{{ $resetUrl ?? request()->url() }}">{{ __('Reset') }}</a>
        </div>
    @elseif(!$embedded || ($pageSize && request()->anyFilled(['per_page', 'sort', 'direction', 'type'])))
        <x-ui.button :href="$resetUrl ?? request()->url()" variant="ghost">{{ __('Reset') }}</x-ui.button>
    @endif
</form>
@if($embedded && count($activeFilters))
    <p class="hidden px-3 py-2 text-sm print:block">{{ __('Filters') }} · {{ implode(' · ', $activeFilters) }}</p>
@endif
