@props(['paginator'])
<div class="space-y-3 text-sm text-slate-600 dark:text-slate-300">
    <p role="status">{{ __('Showing :from–:to of :total results', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</p>
    {{ $paginator->links() }}
</div>
