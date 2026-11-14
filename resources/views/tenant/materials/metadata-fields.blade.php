<div class="grid gap-4 sm:grid-cols-2">
    <x-ui.select name="type" :label="__('Material type')" :value="$material?->type ?? 'base'" :options="['base' => __('Base material'), 'manufactured' => __('Manufactured material')]" />
    <x-ui.select name="is_active" :label="__('Status')" :value="$material ? (int) $material->is_active : 1" :options="[1 => __('Active'), 0 => __('Inactive')]" />
    <div class="sm:col-span-2"><x-ui.select name="parent_id" :label="__('Parent material')" :value="$material?->parent_id" :options="$parents->pluck('name', 'id')" :placeholder="__('None')" /></div>
</div>
