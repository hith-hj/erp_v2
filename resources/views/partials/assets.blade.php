{{--
    Styles / scripts, loaded from the Vite build when one exists.

    Mirrors the guard used by Laravel's welcome view: `@vite` throws when the
    manifest is missing, so the directive is only emitted once a build (or a
    running dev server) is present. Tests therefore render fine without a build.
--}}
<link rel="icon" type="image/png" href="{{ asset('images/logo/colord-sm.png') }}">
<link rel="apple-touch-icon" href="{{ asset('images/logo/colord-sm.png') }}">
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
