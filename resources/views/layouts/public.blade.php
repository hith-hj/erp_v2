<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }} · {{ __('Workspace platform') }}</title>
    @include('partials.assets')
    @include('partials.styles')
    <script>try { if (localStorage.getItem('erp.theme') === 'dark') document.documentElement.classList.add('dark'); } catch (_) {}</script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-5">
            <a href="/" class="flex items-center gap-3 text-lg font-semibold"><x-company-logo class="size-12" />{{ $name }}</a>
            <div class="flex flex-wrap items-center gap-4">
                <x-ui.language-switcher />
                <x-ui.button :href="$kind === 'platform' ? '#workspaces' : $loginUrl">{{ $kind === 'platform' ? __('Find your workspace') : __('Sign in') }}</x-ui.button>
            </div>
        </div>
    </header>
    <main class="mx-auto max-w-6xl px-6 py-16 sm:py-24">
        @include('partials.flash')
        @yield('content')
    </main>
    <footer class="mx-auto max-w-6xl border-t border-slate-200 px-6 py-6 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">
        <div class="flex items-center gap-3"><x-company-logo class="size-10" /><span>{{ $name }} · {{ __('A clear place to manage your work.') }}</span></div>
    </footer>
</body>
</html>
