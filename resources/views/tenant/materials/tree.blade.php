<x-ui.card x-data="materialTree">
    <form method="GET" action="{{ route('tenant.materials.index') }}" class="ui-toolbar ui-toolbar-embedded mb-2 rounded-lg bg-slate-50 dark:bg-slate-950/50">
        <input type="hidden" name="view" value="tree">
        <x-ui.section-tabs :items="$materialViews" />
        <div class="ui-toolbar-search">
            <x-ui.input type="search" name="search" :aria-label="__('Search materials by name')" :placeholder="__('Search materials by name')" :value="$search"
                maxlength="255" autocomplete="off" x-ref="search" x-on:input="filter($event.target.value)" />
        </div>
        @include('tenant.materials.book-filter')
        @if ($materialBooks->isNotEmpty())
            <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
        @endif
        <x-ui.button type="button" variant="secondary" x-show="searching" x-cloak x-on:click="clearSearch()">{{ __('Clear search') }}</x-ui.button>
        <div class="flex flex-wrap gap-1">
            <x-ui.button type="button" variant="secondary" icon="arrows-expand"
                x-on:click="expandAll()" x-bind:disabled="searching || branchIds.size === 0">{{ __('Expand all') }}</x-ui.button>
            <x-ui.button type="button" variant="secondary" icon="arrows-collapse"
                x-on:click="collapseAll()" x-bind:disabled="searching || branchIds.size === 0">{{ __('Collapse all') }}</x-ui.button>
        </div>
        <x-ui.badge tone="neutral">{{ number_format($materialCount) }} {{ __('Materials') }}</x-ui.badge>
    </form>

    <div @if ($search !== '') x-cloak @endif>
        @if ($branches->has(''))
            @include('tenant.materials.tree-branch', [
                'parentId' => '',
                'depth' => 0,
                'canCreateChild' => tenant_can('materials.create'),
                'canMoveMaterial' => tenant_can('materials.update'),
            ])
        @endif
        <div role="status" x-show="searching && visibleNodes.size === 0" x-cloak>
            <x-ui.empty-state icon="diagram-3" :title="__('No results match these filters.')" compact />
        </div>
        @unless ($branches->has(''))
            <div x-show="!searching"><x-ui.empty-state icon="diagram-3" :title="__('No materials yet.')" compact /></div>
        @endunless
    </div>
</x-ui.card>
