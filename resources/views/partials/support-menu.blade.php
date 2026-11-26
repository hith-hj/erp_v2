<div class="fixed bottom-[calc(var(--shell-footer-h)+1rem)] end-4 z-30 print:hidden">
    <button type="button" popovertarget="workspace-support" aria-label="{{ __('Help and support') }}"
        class="flex size-11 items-center justify-center rounded-full bg-primary text-primary-fg shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
        <i class="bi bi-headset text-xl" aria-hidden="true"></i>
    </button>
    <nav popover id="workspace-support" aria-label="{{ __('Help and support') }}" class="workspace-popover workspace-support">
        <h2 class="p-3 font-semibold">{{ __('Help and support') }}</h2>
        <a class="block px-3 py-2 text-sm text-accent" href="{{ route('tenant.user-manual') }}">{{ __('User manual') }}</a>
        @if (config('support.url'))
            <a class="block px-3 py-2 text-sm text-accent" href="{{ config('support.url') }}" target="_blank" rel="noopener noreferrer">{{ __('Contact support') }}</a>
        @endif
        @if (config('support.email'))
            <a class="block px-3 py-2 text-sm text-accent" href="mailto:{{ config('support.email') }}">{{ __('Email support') }}</a>
        @endif
        @unless (config('support.url') || config('support.email'))
            <p class="px-3 pb-3 text-sm text-slate-500">{{ __('Support contact details have not been configured.') }}</p>
        @endunless
    </nav>
</div>
