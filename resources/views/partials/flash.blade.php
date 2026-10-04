{{--
    Flash + validation feedback. Included by both layouts so every form gets
    consistent error rendering.

    One component per case rather than three hand-rolled divs: `x-ui.alert`
    owns the tone, the icon, the ring and the ARIA role, so feedback looks the
    same everywhere and cannot drift between screens.
--}}
@if (session('status'))
    <x-ui.alert type="success" class="mb-4">{{ session('status') }}</x-ui.alert>
@endif

@if (session('error'))
    <x-ui.alert type="danger" class="mb-4">{{ session('error') }}</x-ui.alert>
@endif

@if ($errors->any())
    <x-ui.alert type="danger" class="mb-4">
        <ul class="list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-ui.alert>
@endif
