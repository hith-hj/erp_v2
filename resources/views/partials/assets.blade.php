{{--
    Styles / scripts, loaded from the Vite build when one exists.

    Mirrors the guard used by Laravel's welcome view: `@vite` throws when the
    manifest is missing, so the directive is only emitted once a build (or a
    running dev server) is present. Tests therefore render fine without a build.
--}}
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
