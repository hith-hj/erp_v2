@props(['full' => false])
<span {{ $attributes->class('inline-flex shrink-0 items-center justify-center') }}>
    <img src="{{ asset('images/logo/'.($full ? 'rgb.png' : 'colord-sm.png')) }}" alt="Run Quick Tech" width="{{ $full ? 5906 : 3470 }}" height="{{ $full ? 5906 : 3470 }}"
         class="h-full w-full object-contain dark:hidden print:!block" decoding="async">
    <img src="{{ asset('images/logo/'.($full ? 'white.png' : 'white-sm.png')) }}" alt="Run Quick Tech" width="{{ $full ? 5906 : 2423 }}" height="{{ $full ? 5906 : 3661 }}"
         class="hidden h-full w-full object-contain dark:block print:!hidden" decoding="async">
</span>
