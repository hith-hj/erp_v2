@extends('layouts.tenant')
@section('heading', $material->name)
@section('actions')<x-ui.button :href="route('tenant.materials.show', $material->id)" variant="secondary">{{ __('Material details') }}</x-ui.button>@endsection
@section('content')
    @php
        $activeMaterialTab = 'price-cards';
        $canEdit = $material->is_active && tenant_can('material-prices.update');
        $canArchive = tenant_can('material-prices.delete');
        $showActions = $canEdit || $canArchive;
        $listParameters = ['material' => $material->id];
        if ($cards->currentPage() > 1) {
            $listParameters['page'] = $cards->currentPage();
        }
    @endphp

    <div class="space-y-6">
        @include('tenant.materials.tabs')

        <section aria-labelledby="price-cards-heading" class="space-y-3">
            <h2 id="price-cards-heading" class="text-base font-semibold">{{ __('Price cards') }}</h2>
            <x-ui.table :label="__('Price cards')">
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Unit') }}</x-ui.table.heading>
                        <x-ui.table.heading align="end">{{ __('Unit price') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                        @if ($showActions)
                            <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
                        @endif
                    </tr>
                </x-slot:head>

                @forelse ($cards as $card)
                    <x-ui.table.row :class="$canEdit && $editingCard?->id === $card->id ? 'bg-slate-50 dark:bg-slate-800/50' : ''">
                        <x-ui.table.cell class="font-medium">{{ $card->name }}</x-ui.table.cell>
                        <x-ui.table.cell class="whitespace-nowrap">
                            @if ($card->unit)
                                {{ $card->unit->name }} · <bdi>{{ $card->unit->code }}</bdi>
                            @else
                                —
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell numeric class="font-semibold">
                            <bdi dir="ltr">{{ display_money($card->price) }} {{ $card->currency?->code }}</bdi>
                        </x-ui.table.cell>
                        <x-ui.table.cell>
                            <x-ui.badge :tone="$card->is_active ? 'success' : 'neutral'">{{ $card->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
                        </x-ui.table.cell>
                        @if ($showActions)
                            <x-ui.table.actions>
                                @if ($canEdit)
                                    <x-ui.table.action :href="route('tenant.materials.price-cards', [...$listParameters, 'edit' => $card->id]).'#price-card-form'" icon="pencil">{{ __('Edit') }}</x-ui.table.action>
                                @endif
                                @if ($canArchive)
                                    <form method="POST" action="{{ route('tenant.materials.price-cards.destroy', [$material->id, $card->id]) }}" data-confirm="{{ __('Archive this record?') }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="version" value="{{ $card->version }}">
                                        <x-ui.table.action type="submit" icon="archive" destructive>{{ __('Archive') }}</x-ui.table.action>
                                    </form>
                                @endif
                            </x-ui.table.actions>
                        @endif
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell :colspan="$showActions ? 5 : 4">
                            <x-ui.empty-state icon="tag" :title="__('No price cards yet.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse

                @if ($cards->total() > 0)
                    <x-slot:footer><x-ui.table.pagination :paginator="$cards" /></x-slot:footer>
                @endif
            </x-ui.table>
        </section>

        @if ($material->is_active && ($editingCard ? $canEdit : tenant_can('material-prices.create')))
            <x-ui.card id="price-card-form" class="scroll-mt-24" :title="$editingCard ? __('Edit price card') : __('Add price card')">
                <form method="POST" action="{{ $editingCard ? route('tenant.materials.price-cards.update', [$material->id, $editingCard->id]) : route('tenant.materials.price-cards.store', $material->id) }}" class="space-y-4">
                    @csrf
                    @if ($editingCard)
                        @method('PUT')
                        <input type="hidden" name="version" value="{{ $editingCard->version }}">
                    @endif

                    <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-6">
                        @include('tenant.materials.price-card-fields', ['priceCard' => $editingCard])
                    </div>

                    <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        @if ($editingCard)
                            <x-ui.button :href="route('tenant.materials.price-cards', $listParameters).'#price-cards-heading'" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                        @endif
                        <x-ui.button type="submit" :icon="$editingCard ? 'check-lg' : 'plus-lg'">{{ $editingCard ? __('Save') : __('Add price card') }}</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @endif
    </div>
@endsection
