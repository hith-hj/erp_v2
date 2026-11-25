<x-ui.card :title="__('Material books')">
    <form method="POST" action="{{ route('tenant.materials.books.update', $material->id) }}" class="space-y-4">
        @csrf @method('PUT')
        <input type="hidden" name="_material_tab" value="books">
        <input type="hidden" name="version" value="{{ $material->version }}">
        <div class="grid max-h-96 gap-3 overflow-y-auto sm:grid-cols-2">
            @forelse ($bookChoices as $id => $name)
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <input type="checkbox" name="book_ids[]" value="{{ $id }}" @checked(in_array($id, old('book_ids', $selectedBooks), true)) @disabled(!tenant_can('materials.update'))>
                    <span>{{ $name }}</span>
                </label>
            @empty
                <p>{{ __('No material books yet.') }}</p>
            @endforelse
        </div>
        @if (tenant_can('materials.update'))<x-ui.button type="submit">{{ __('Save') }}</x-ui.button>@endif
        @if (tenant_can('material-books.create'))<x-ui.button :href="route('tenant.material-books.create')" variant="secondary">{{ __('Create material book') }}</x-ui.button>@endif
    </form>
</x-ui.card>
