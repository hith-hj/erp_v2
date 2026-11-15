@props(['searchLabel' => null, 'resetUrl' => null])
<form method="GET" class="ui-toolbar grid items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800 sm:grid-cols-2 lg:flex lg:flex-wrap">
    @foreach (request()->only(['sort', 'direction']) as $key => $value)
        @if (is_scalar($value))
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach
    <div class="ui-toolbar-search lg:min-w-64 lg:flex-1"><x-ui.input name="search" :label="$searchLabel ?? __('Search')" :value="request('search')" /></div>
    {{ $slot }}
    <div class="ui-toolbar-size lg:w-32"><x-ui.select name="per_page" :label="__('Rows per page')" :selected="request('per_page', 25)" :options="[15 => 15, 25 => 25, 50 => 50, 100 => 100]" /></div>
    <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
    <x-ui.button :href="$resetUrl ?? request()->url()" variant="ghost">{{ __('Reset') }}</x-ui.button>
</form>
