{{-- Row actions share one size, border treatment, and icon + label layout. --}}
@props(['href' => null, 'icon', 'type' => 'button', 'destructive' => false])

<x-ui.button :href="$href" :icon="$icon" :type="$type"
             :variant="$destructive ? 'outline-danger' : 'secondary'" size="sm" {{ $attributes }}>
    {{ $slot }}
</x-ui.button>
