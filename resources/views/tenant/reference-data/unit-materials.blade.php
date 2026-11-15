<x-ui.help :text="__('Default units and conversion rates belong to each material. Configure them from the material page.')" />
<x-ui.table>
    <x-slot:head>
        <tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Default unit by material') }}</x-ui.table.heading></tr>
    </x-slot:head>
    @forelse ($unitMaterials as $mapping)
        <x-ui.table.row>
            <x-ui.table.cell>
                @if ($mapping->material)
                    <a class="font-medium text-accent hover:underline" href="{{ route('tenant.materials.units', $mapping->material_id) }}">{{ $mapping->material->name }}</a>
                @else
                    <span>{{ __('Archived material') }}</span>
                @endif
            </x-ui.table.cell>
            <x-ui.table.cell>
                @if ($mapping->default_slot === 1)
                    <x-ui.badge tone="success" icon="star-fill">{{ __('Default') }}</x-ui.badge>
                @else
                    <span class="font-mono tabular-nums" dir="ltr">1 {{ $record->code }} = {{ display_decimal($mapping->rate_to_default) }} {{ $mapping->defaultUnit?->code }}</span>
                @endif
            </x-ui.table.cell>
        </x-ui.table.row>
    @empty
        <x-ui.table.row><x-ui.table.cell colspan="2"><x-ui.empty-state icon="rulers" :title="__('No material conversions configured.')" /></x-ui.table.cell></x-ui.table.row>
    @endforelse
</x-ui.table>
<x-ui.table.pagination :paginator="$unitMaterials" />
