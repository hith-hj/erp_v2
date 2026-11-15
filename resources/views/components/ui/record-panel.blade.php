@props(['name'])
<section {{ $attributes->class('space-y-4') }} data-record-panel id="record-panel-{{ $name }}" role="tabpanel" aria-labelledby="record-tab-{{ $name }}" tabindex="0" x-show="active === @js($name)">
    {{ $slot }}
</section>
