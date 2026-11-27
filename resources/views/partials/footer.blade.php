{{--
    Small page footer.

    Expects (provided by `layouts.app`):
      * $brand — ['name', ...], $context — 'central' | 'tenant'
--}}
<footer class="flex min-h-[var(--shell-footer-h)] shrink-0 items-center border-t border-slate-200 bg-white/60 px-4 py-2 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-400 sm:px-6 lg:px-8">
    <div class="flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <p>{{ $context === 'central' ? __('Central administration') : __('Workspace for :name', ['name' => $brand['name']]) }}</p>
        <p class="flex items-center gap-2"><x-company-logo class="size-7" /> RQT Distributed Finance &copy; {{ date('Y') }}</p>
    </div>
</footer>
