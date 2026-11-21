@php($appLinks = $tenant ? app(\App\Services\Tenancy\AppSetup::class)->links($tenant) : [])
@if ($appLinks)
    <x-ui.dashboard-section :title="__('App setup')" :open="false">
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ($appLinks as $link)
                <figure class="min-w-0 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <figcaption class="text-center text-sm font-semibold">{{ __($link['label']) }}</figcaption>
                    <canvas data-app-setup-qr="{{ $link['url'] }}" width="160" height="160" class="my-2 mx-auto max-w-full"></canvas>
                    <p class="text-center break-all text-xs text-slate-500 dark:text-slate-400" dir="ltr">{{ $link['url'] }}</p>
                </figure>
            @endforeach
        </div>
    </x-ui.dashboard-section>
@endif
