@props(['title', 'description' => null, 'icon' => 'grid', 'eyebrow' => null])
@if (request()->routeIs('tenant.*'))
    <section {{ $attributes->class('tenant-context flex flex-wrap items-center justify-between gap-2 text-sm') }} aria-label="{{ $title }}">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            @if ($description)<x-ui.help :text="$description" :label="$title" />@endif
            {{ $slot }}
        </div>
        @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
    </section>
@else
<section {{ $attributes->class('relative overflow-hidden rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800 sm:p-7') }}>
    <div class="absolute inset-y-0 start-0 w-1 bg-primary" aria-hidden="true"></div>
    <div class="flex flex-col justify-between gap-5 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="flex min-w-0 items-start gap-4">
            <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-primary/10 text-2xl text-accent"><x-ui.icon :name="$icon" /></span>
            <div class="min-w-0">
                @if ($eyebrow)<p class="mb-1 text-xs font-semibold tracking-wide text-accent">{{ $eyebrow }}</p>@endif
                <h2 class="break-words text-xl font-semibold tracking-tight text-slate-900 dark:text-white sm:text-2xl">{{ $title }}</h2>
                @if ($description)<p class="mt-2 max-w-2xl break-words text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ $description }}</p>@endif
                @if ($slot->isNotEmpty())<div class="mt-3 flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
            </div>
        </div>
        @isset($actions)<div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
    </div>
</section>
@endif
