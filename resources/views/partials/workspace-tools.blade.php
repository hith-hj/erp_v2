<button type="button" popovertarget="workspace-tools" aria-label="{{ __('Tools') }}" title="{{ __('Tools') }}"
    class="grid size-9 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i></button>
<nav popover id="workspace-tools" aria-label="{{ __('Tools') }}" class="workspace-popover">
    <h2 class="p-3 font-semibold">{{ __('Tools') }}</h2>
    @foreach (['Conversations' => 'chat-dots', 'Notes' => 'journal-text', 'Correspondence' => 'envelope'] as $label => $icon)
        <div class="flex items-center gap-2 px-3 py-2 text-sm text-slate-500">
            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i><span>{{ __($label) }}</span>
            <span class="ms-auto text-xs">{{ __('Coming soon') }}</span>
        </div>
    @endforeach
    <a href="{{ route('tenant.user-manual') }}" class="flex items-center gap-2 p-3 text-sm text-accent"><i class="bi bi-book" aria-hidden="true"></i>{{ __('User manual') }}</a>
</nav>
