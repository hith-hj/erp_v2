{{--
    Small page footer.

    Expects (provided by `layouts.app`):
      * $brand — ['name', ...], $context — 'central' | 'tenant'
--}}
<footer class="border-t border-slate-200 bg-white/60 px-4 py-3 text-xs text-slate-500 dark:bg-slate-900/40 dark:text-slate-400 sm:px-6 lg:px-8">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <p>&copy; {{ date('Y') }} {{ $brand['name'] }}</p>
        <p>{{ $context === 'central' ? 'Central administration' : 'Tenant workspace' }}</p>
    </div>
</footer>