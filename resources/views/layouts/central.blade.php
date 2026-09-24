<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'Central Admin')</title>

        @include('partials.assets')
        {{-- tailwind --}}
        <script src="https://cdn.tailwindcss.com"></script>
        <script>
            tailwind.config = {
                darkMode: 'class',
                plugins: [
                    function({ addVariant }) {
                        addVariant('dark', '&:where(.dark, .dark *)');
                    }
                ]
            }
        </script>
        <!-- bootstrap icons -->
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    </head>
    <body class="min-h-screen bg-slate-100 font-sans text-slate-900 antialiased">
        <header class="bg-slate-900 text-slate-100">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <a href="{{ route('central.dashboard') }}" class="font-semibold">Central Admin</a>

                @auth('central')
                    <nav class="flex items-center gap-4 text-sm">
                        <a href="{{ route('central.dashboard') }}" class="hover:underline">Dashboard</a>
                        <a href="{{ route('central.tenants.index') }}" class="hover:underline">Tenants</a>
                        <span class="text-slate-400">{{ auth('central')->user()->email }}</span>
                        <form method="POST" action="{{ route('central.logout') }}">
                            @csrf
                            <button type="submit" class="hover:underline">Log out</button>
                        </form>
                    </nav>
                @endauth
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-8">
            @include('partials.flash')

            @yield('content')
        </main>
    </body>
</html>
