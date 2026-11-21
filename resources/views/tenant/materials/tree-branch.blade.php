<ul class="space-y-1">
    @foreach ($branches[$parentId] as $node)
        @php
            $hasChildren = $branches->has($node->id);
            $isExpanded = $hasChildren && isset($expanded[$node->id]);
        @endphp
        <li data-material-id="{{ $node->id }}" data-material-parent="{{ $parentId }}" data-material-name="{{ $node->name }}"
            data-material-open="{{ $isExpanded ? 'true' : 'false' }}" x-show="isVisible(@js($node->id))">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                @if ($hasChildren)
                    <button type="button" x-on:click="toggleBranch(@js($node->id))" x-bind:aria-expanded="isOpen(@js($node->id))"
                        x-bind:disabled="searching"
                        aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                        aria-controls="material-children-{{ $node->id }}"
                        aria-label="{{ $isExpanded ? __('Collapse :name', ['name' => $node->name]) : __('Expand :name', ['name' => $node->name]) }}"
                        x-bind:aria-label="isOpen(@js($node->id)) ? @js(__('Collapse :name', ['name' => $node->name])) : @js(__('Expand :name', ['name' => $node->name]))"
                        class="grid size-8 shrink-0 place-items-center rounded border border-slate-200 text-accent disabled:opacity-60 dark:border-slate-700">
                        <span x-show="!isOpen(@js($node->id))" @if ($isExpanded) x-cloak @endif><x-ui.icon name="plus" /></span>
                        <span x-show="isOpen(@js($node->id))" @unless ($isExpanded) x-cloak @endunless><x-ui.icon name="dash" /></span>
                    </button>
                @else
                    <span class="grid size-8 shrink-0 place-items-center text-slate-500" aria-hidden="true">
                        <x-ui.icon name="box-seam" />
                    </span>
                @endif
                <a href="{{ route('tenant.materials.show', $node->id) }}" class="min-w-0 break-words text-sm font-semibold hover:text-accent hover:underline">
                    <span x-show="!highlights.has(@js($node->id))">{{ $node->name }}</span>
                    <template x-for="(part, index) in highlights.get(@js($node->id)) || []" x-bind:key="index">
                        <span x-text="part.text" x-bind:class="part.match && 'rounded-sm bg-amber-200 text-amber-950 dark:bg-amber-300'"></span>
                    </template>
                </a>
                @unless ($node->is_active)
                    <x-ui.badge tone="neutral">{{ __('Inactive') }}</x-ui.badge>
                @endunless
                <div class="ms-auto flex flex-wrap items-center gap-1">
                    @if ($canCreateChild)
                        <x-ui.button :href="route('tenant.materials.create', ['parent_id' => $node->id, 'view' => 'tree'])" variant="secondary" size="sm" icon="plus-lg">{{ __('Create child') }}</x-ui.button>
                    @endif
                    @if ($canMoveMaterial)
                        <x-ui.button :href="route('tenant.materials.move-form', $node->id)" variant="secondary" size="sm" icon="arrow-left-right">{{ __('Move') }}</x-ui.button>
                    @endif
                </div>
            </div>
            @if ($hasChildren)
                <div id="material-children-{{ $node->id }}" x-show="isOpen(@js($node->id))" @unless ($isExpanded) x-cloak @endunless
                    @class(['border-s border-slate-200 dark:border-slate-700', 'ms-3 ps-2' => $depth < 6])>
                    @include('tenant.materials.tree-branch', ['parentId' => $node->id, 'depth' => $depth + 1])
                </div>
            @endif
        </li>
    @endforeach
</ul>
