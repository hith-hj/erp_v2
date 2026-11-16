@extends('layouts.tenant')

@section('heading', __('Settings'))

@section('subtitle', __('Tenant preferences and the stored configuration of this workspace.'))

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card :title="__('Appearance')">
            @can('settings.update')
            <form method="POST" action="{{ route('tenant.settings.update') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                @method('PUT')

                <div class="w-36 flex">
               
                    <x-ui.input name="primary_color" type="color" :label="__('Primary colour')"
                                :value="old('primary_color', $primaryColor)" class="h-10 w-20"/>
                                 <x-ui.help :text="__('The primary colour drives the navigation, buttons and highlights of this workspace.')" />
                </div>

                <x-ui.button type="submit" icon="check-lg">{{ __('Save appearance') }}</x-ui.button>
                <x-ui.help :text="__('Theme, direction and side-nav style are saved per device in this browser.')" />
            </form>
            @endcan

            
        </x-ui.card>

        <div class="lg:col-span-2">
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>{{ __('Key') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Value') }}</x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($settings as $setting)
                    <x-ui.table.row>
                        <x-ui.table.cell class="font-mono">{{ $setting->key }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $setting->value }}</x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="2">
                            <x-ui.empty-state icon="gear" :title="__('No settings.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>
    </div>
@endsection
