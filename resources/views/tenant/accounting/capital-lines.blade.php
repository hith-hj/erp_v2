<form method="POST" action="{{ route('tenant.accounting.capital-lines') }}" class="my-4 space-y-4"
    x-data="{ lines: @js(old('lines', [['contributor_name' => '', 'cashier_id' => '', 'amount' => '']])) }">
    @csrf
    <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
    @php
        $capitalOperations = [];
        if (tenant_can('accounting.contribute')) $capitalOperations['capital-contribution'] = __('Capital contribution');
        if (tenant_can('accounting.withdraw')) $capitalOperations['capital-withdrawal'] = __('Capital withdrawal');
    @endphp
    <x-ui.select name="kind" :label="__('Kind')" :options="$capitalOperations" :value="old('kind')" required />
    <template x-for="(line, index) in lines" :key="index">
        <div class="grid items-end gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700 sm:grid-cols-4">
            <label class="text-sm">{{ __('Contributor') }}<input :name="'lines['+index+'][contributor_name]'" x-model="line.contributor_name" required maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 bg-transparent p-2 dark:border-slate-600"></label>
            <label class="text-sm">{{ __('Cashier') }}<select :name="'lines['+index+'][cashier_id]'" x-model="line.cashier_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2 dark:border-slate-600 dark:bg-slate-900"><option value="">{{ __('Select') }}</option>@foreach ($capitalCashiers as $cashier)<option value="{{ $cashier->id }}">{{ $cashier->name }} · {{ $cashier->currency?->code }}</option>@endforeach</select></label>
            <label class="text-sm">{{ __('Amount') }}<input :name="'lines['+index+'][amount]'" x-model="line.amount" required inputmode="decimal" class="mt-1 block w-full rounded-lg border border-slate-300 bg-transparent p-2 dark:border-slate-600"></label>
            <x-ui.button type="button" variant="ghost" @click="lines.splice(index, 1)" x-bind:disabled="lines.length === 1">{{ __('Remove') }}</x-ui.button>
        </div>
    </template>
    <x-ui.button type="button" variant="secondary" @click="lines.push({contributor_name: '', cashier_id: '', amount: ''})" x-bind:disabled="lines.length >= 50">{{ __('Add contributor line') }}</x-ui.button>
    <x-ui.textarea name="reason" :label="__('Reason')" :value="old('reason')" required maxlength="500" />
    <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
        <x-ui.button type="button" variant="secondary" @click="$refs.capitalDialog.close()">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="submit">{{ __('Post capital lines') }}</x-ui.button>
    </div>
</form>
