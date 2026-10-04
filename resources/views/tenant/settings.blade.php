@extends('layouts.tenant')

@section('heading', 'Settings')

@section('subtitle', 'Tenant preferences and the stored configuration of this workspace.')

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="Appearance">
            <p class="text-sm text-slate-500 dark:text-slate-400">
                The primary colour drives the navigation, buttons and highlights of this
                tenant's layout.
            </p>

            <form method="POST" action="{{ route('tenant.settings.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                @method('PUT')

                <div class="w-36">
                    <x-ui.input name="primary_color" type="color" label="Primary colour"
                                :value="old('primary_color', $primaryColor)" class="h-10 w-20"/>
                </div>

                <x-ui.button type="submit" icon="check-lg">Save appearance</x-ui.button>
            </form>

            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                Theme, direction and side-nav style are saved per device in this browser.
            </p>
        </x-ui.card>

        <div class="lg:col-span-2">
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>Key</x-ui.table.heading>
                        <x-ui.table.heading>Value</x-ui.table.heading>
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
                            <x-ui.empty-state icon="gear" title="No settings." compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>
    </div>
@endsection