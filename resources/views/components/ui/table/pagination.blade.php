@props(['paginator', 'compact' => false])
<div @class(['text-sm text-slate-600 dark:text-slate-300', 'space-y-3' => !$compact, 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2' => $compact])>
    <p role="status">{{ __('Showing :from–:to of :total results', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</p>
    {{ $compact ? $paginator->links('pagination::simple-tailwind') : $paginator->links() }}
</div>
