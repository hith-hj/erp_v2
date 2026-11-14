<div class="flex items-start gap-4 rounded-xl border border-primary/15 bg-primary/5 p-5">
    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-primary/10 text-xl text-accent">
        <x-ui.icon :name="$resource->icon()" />
    </span>
    <div class="min-w-0">
        <p class="text-xs font-semibold uppercase tracking-wide text-accent">{{ __('Reference data') }}</p>
        <h2 class="mt-1 text-lg font-semibold">{{ $title ?? $resource->label() }}</h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $resource->description() }}</p>
    </div>
</div>
