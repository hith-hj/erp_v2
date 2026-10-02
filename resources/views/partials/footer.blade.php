{{--
    Small page footer.

    Expects (provided by `layouts.app`):
      * $brand — ['name', ...], $context — 'central' | 'tenant'
--}}
<footer class="border-t border-slate-200 bg-white/60 px-2 py-2 text-xs text-slate-500 dark:bg-slate-900/40 dark:text-slate-400 sm:px-4 lg:px-6">
    <div class="flex flex-col md:flex-row items-center justify-between gap-x-4 gap-y-1">
        <p>{{ $context === 'central' ? 'Central administration' : " {$brand['name']}  workspace" }}</p>
        <p>RQT Distributed Finance &copy; {{ date('Y') }}</p>
    </div>
</footer>