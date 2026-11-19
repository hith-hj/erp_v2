@props(['title', 'open' => true])

<details @if ($open) open @endif {{ $attributes->class('overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800') }}>
    <summary class="cursor-pointer px-4 py-3 text-sm font-semibold hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary dark:hover:bg-slate-800">{{ $title }}</summary>
    <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">{{ $slot }}</div>
</details>
