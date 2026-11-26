@props(['remainingLabel' => 'Balance after operation', 'showExchange' => true])
<div x-cloak x-show="preview" aria-live="polite" {{ $attributes->class('rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800') }}>
<dl class="grid grid-cols-2 gap-2 @if($showExchange) lg:grid-cols-4 @endif">
    <div><dt>{{ __('Cash amount') }}</dt><dd class="font-semibold"><bdi x-text="preview?.cash"></bdi></dd></div>
    @if ($showExchange)
        <div><dt>{{ __('Converted amount') }}</dt><dd class="font-semibold"><bdi x-text="preview?.converted"></bdi></dd></div>
        <div><dt>{{ __('Exchange rate') }}</dt><dd class="font-semibold"><bdi x-text="preview?.rate"></bdi></dd></div>
    @endif
    <div x-show="preview?.remaining"><dt>{{ __($remainingLabel) }}</dt><dd class="font-semibold"><bdi x-text="preview?.remaining"></bdi></dd></div>
</dl>
    <p x-show="preview?.exceeds" class="mt-2 text-red-700 dark:text-red-300">{{ __('The amount exceeds the available balance.') }}</p>
</div>
