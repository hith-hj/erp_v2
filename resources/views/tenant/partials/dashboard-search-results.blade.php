<div class="mt-4 space-y-3" aria-live="polite">
    @forelse ($searchGroups as $group)
        <details open class="rounded-lg border border-slate-200 dark:border-slate-700">
            <summary class="cursor-pointer px-3 py-2 text-sm font-medium">{{ $group['label'] }} <span class="text-slate-500">({{ count($group['records']) }}{{ $group['more'] ? '+' : '' }})</span></summary>
            <ul class="space-y-1 border-s border-slate-200 ms-4 px-3 pb-2 dark:border-slate-700">
                @foreach ($group['records'] as $record)
                    <li><a href="{{ $record['url'] }}" class="flex min-w-0 items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-primary/10 hover:text-primary"><x-ui.icon name="file-earmark-text" /><span class="break-words">{{ $record['label'] }}</span><span class="ms-auto shrink-0 text-xs text-slate-500">{{ substr($record['id'], -6) }}</span></a></li>
                @endforeach
            </ul>
            @if ($group['more'])<a href="{{ $group['url'] }}" class="block px-3 pb-3 text-sm text-primary">{{ __('View all matches') }}</a>@endif
        </details>
    @empty
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('No matching records found.') }}</p>
    @endforelse
</div>
