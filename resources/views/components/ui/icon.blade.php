{{--
    A Bootstrap Icons glyph (loaded from the CDN in `partials.assets`).

    Icons are the only non-Tailwind class in the interface, and they carry no
    styling of their own: size and colour come from the Tailwind utilities the
    caller passes (`size-4 text-primary`), so they follow the theme like
    everything else.

    `name` accepts the bare icon name (`speedometer2`) or the prefixed one
    (`bi-speedometer2`) — nav definitions use the bare form.

    <x-ui.icon name="speedometer2" class="size-4 text-primary" />
--}}
@props(['name'])

@php
    $glyph = str_starts_with($name, 'bi-') ? $name : 'bi-'.$name;
@endphp

<i {{ $attributes->merge(['class' => 'bi '.$glyph]) }} aria-hidden="true"></i>
