@props(['title', 'description' => null, 'open' => false])
<details {{ $attributes->class('ui-document-section group rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900 print:shadow-none') }} @if($open || $errors->any()) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-5 py-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
        <span @class(['flex flex-wrap items-center gap-1' => request()->routeIs('tenant.*')])><span class="block text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</span>
            @if ($description)
                @if (request()->routeIs('tenant.*'))
                    <x-ui.help :text="$description" :label="$title" />
                @else
                    <span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">{{ $description }}</span>
                @endif
            @endif
        </span>
        <span aria-hidden="true" class="text-slate-400 transition group-open:rotate-180">⌄</span>
    </summary>
    <div class="border-t border-slate-100 p-5 dark:border-slate-800">{{ $slot }}</div>
</details>
