<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'Tenant')</title>

        @include('partials.assets')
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
        <header class="bg-indigo-900 text-indigo-50">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <a href="{{ route('tenant.dashboard') }}" class="font-semibold">
                    {{ tenant()?->name ?? 'Tenant' }}
                </a>

                @auth('tenant')
                    <nav class="flex items-center gap-4 text-sm">
                        <a href="{{ route('tenant.dashboard') }}" class="hover:underline">Dashboard</a>
                        <a href="{{ route('tenant.operational-databases.index') }}" class="hover:underline">Databases</a>
                        <a href="{{ route('tenant.materials.index') }}" class="hover:underline">Materials</a>
                        <a href="{{ route('tenant.settings') }}" class="hover:underline">Settings</a>
                        <span class="text-indigo-300">{{ auth('tenant')->user()->email }}</span>
                        <form method="POST" action="{{ route('tenant.logout') }}">
                            @csrf
                            <button type="submit" class="hover:underline">Log out</button>
                        </form>
                    </nav>
                @endauth
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-8">
            @if (operationalDatabase())
                <p class="mb-4 text-xs text-slate-500">
                    Active operational database: <span class="font-mono">{{ operationalDatabase()->name }}</span>
                </p>
            @endif

            @include('partials.flash')

            @yield('content')
        </main>
    </body>
</html>
