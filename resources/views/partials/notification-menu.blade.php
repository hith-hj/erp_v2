<div x-data="{ unread: @js($unreadCount ?? 0), items: [], loading: false, failed: false,
    async load() {
        this.loading = true; this.failed = false;
        try {
            const response = await fetch(@js(route('tenant.notifications.index')), { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error();
            const data = await response.json();
            this.items = data.notifications.data.slice(0, 5);
            this.unread = data.unreadCount;
        } catch { this.failed = true; }
        finally { this.loading = false; }
    } }">
    <button type="button" popovertarget="notification-preview" x-on:click="load()" aria-label="{{ __('Notifications') }}"
        class="relative grid size-9 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
        <i class="bi bi-bell text-lg" aria-hidden="true"></i>
        <span x-cloak x-show="unread > 0" x-text="unread > 99 ? '99+' : unread" class="absolute end-0 top-0 rounded-full bg-primary px-1 text-xs text-primary-fg"></span>
    </button>
    <div popover id="notification-preview" aria-label="{{ __('Notifications') }}" class="workspace-popover">
        <h2 class="border-b border-slate-200 p-3 font-semibold dark:border-slate-700">{{ __('Latest notifications') }}</h2>
        <p x-show="loading" role="status" class="p-3 text-sm">{{ __('Loading…') }}</p>
        <div x-show="!loading">
            <p x-show="failed" role="alert" class="p-3 text-sm">{{ __('Could not load notifications.') }} <button type="button" x-on:click="load()" class="text-accent underline">{{ __('Retry') }}</button></p>
            <p x-show="!failed && !items.length" class="p-3 text-sm">{{ __('No notifications yet.') }}</p>
            <template x-for="item in items" :key="item.id">
                <article class="border-b border-slate-100 p-3 text-sm dark:border-slate-800" x-bind:class="!item.read_at ? 'bg-primary/5' : ''">
                    <template x-if="item.url"><a :href="item.url" x-on:click="if (item.kind === 'note.reminder') { $event.preventDefault(); $dispatch('open-personal-notes', { id: item.subject_id }); $el.closest('[popover]').hidePopover(); }" class="block font-medium text-accent" x-text="item.title"></a></template>
                    <template x-if="!item.url"><p x-text="item.title"></p></template>
                    <time :datetime="item.created_at" x-text="new Date(item.created_at).toLocaleString(document.documentElement.lang)" class="text-xs text-slate-500"></time>
                </article>
            </template>
        </div>
        <a href="{{ route('tenant.notifications.index') }}" class="block p-3 text-center text-sm font-medium text-accent">{{ __('View all') }}</a>
    </div>
</div>
