@props(['items'])
<nav aria-label="{{ __('Record sections') }}" class="ui-section-tabs flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1.5 dark:bg-slate-950">
    @foreach ($items as $item)
        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif @class(['inline-flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-medium transition', 'bg-white text-accent shadow-sm dark:bg-slate-800' => $item['active'], 'text-slate-500 hover:bg-white/60 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! $item['active']])><x-ui.icon :name="$item['icon']" />{{ $item['label'] }}</a>
    @endforeach
</nav>
