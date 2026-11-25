@extends('layouts.tenant')
@section('heading', $material->name)
@section('actions')<x-ui.button :href="route('tenant.materials.show', $material->id)" variant="secondary">{{ __('Material details') }}</x-ui.button>@endsection
@section('content')
    @php($activeMaterialTab = 'price-cards')
    <div class="space-y-4">
        @include('tenant.materials.tabs')
        <h2 class="text-base font-semibold">{{ __('Price cards') }}</h2>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($cards as $card)
                <x-ui.card :title="$card->name">
                    <p class="text-xl font-semibold tabular-nums" dir="ltr">{{ display_money($card->price) }} {{ $card->currency?->code }}</p>
                    <p class="mt-2 text-sm">{{ $card->unit?->name }} · {{ $card->unit?->code }}</p>
                    <x-ui.badge :tone="$card->is_active ? 'success' : 'neutral'">{{ $card->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
                    @if (tenant_can('material-prices.update'))
                        <x-ui.button :href="route('tenant.materials.price-cards', ['material' => $material->id, 'edit' => $card->id])" variant="secondary">{{ __('Edit') }}</x-ui.button>
                    @endif
                    @if (tenant_can('material-prices.delete'))
                        <form method="POST" action="{{ route('tenant.materials.price-cards.destroy', [$material->id, $card->id]) }}" class="mt-3" data-confirm="{{ __('Archive this record?') }}">
                            @csrf @method('DELETE')<input type="hidden" name="version" value="{{ $card->version }}">
                            <x-ui.button type="submit" variant="ghost">{{ __('Archive') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @empty
                <p class="text-sm text-slate-500">{{ __('No price cards yet.') }}</p>
            @endforelse
        </div>
        <x-ui.table.pagination :paginator="$cards" />
        @if (($editingCard ? tenant_can('material-prices.update') : tenant_can('material-prices.create')) && $material->is_active)
            <x-ui.card :title="$editingCard ? __('Edit price card') : __('Add price card')">
                <form method="POST" action="{{ $editingCard ? route('tenant.materials.price-cards.update', [$material->id, $editingCard->id]) : route('tenant.materials.price-cards.store', $material->id) }}" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @csrf
                    @if ($editingCard) @method('PUT')<input type="hidden" name="version" value="{{ $editingCard->version }}">@endif
                    @include('tenant.materials.price-card-fields', ['priceCard' => $editingCard])
                    <x-ui.button type="submit">{{ $editingCard ? __('Save') : __('Add price card') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
@endsection
