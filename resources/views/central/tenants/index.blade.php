@extends('layouts.central')

@section('heading', 'Tenants')

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="overflow-hidden rounded-lg bg-white dark:bg-slate-900 shadow lg:col-span-2">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 text-start text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Domains</th>
                        <th class="px-4 py-3">Databases</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($tenants as $tenant)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $tenant->name }}</td>
                            <td class="px-4 py-3">{{ $tenant->status->value }}</td>
                            <td class="px-4 py-3">{{ $tenant->domains_count }}</td>
                            <td class="px-4 py-3">{{ $tenant->databases_count }}</td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('central.tenants.show', $tenant) }}"
                                   class="text-indigo-600 hover:underline">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">No tenants yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div class="border-t border-slate-100 dark:border-slate-800 px-4 py-3 text-sm">
                {{ $tenants->links() }}
            </div>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <h2 class="mb-4 font-semibold">Provision a tenant</h2>

            <form method="POST" action="{{ route('central.tenants.store') }}" class="space-y-3 text-sm">
                @csrf

                <div>
                    <label for="name" class="mb-1 block font-medium">Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="domain" class="mb-1 block font-medium">Primary domain</label>
                    <input id="domain" name="domain" type="text" value="{{ old('domain') }}"
                           placeholder="acme.localhost" required
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="admin_email" class="mb-1 block font-medium">Tenant admin email</label>
                    <input id="admin_email" name="admin_email" type="email" value="{{ old('admin_email') }}" required
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="admin_password" class="mb-1 block font-medium">Tenant admin password</label>
                    <input id="admin_password" name="admin_password" type="password" required minlength="8"
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="plan" class="mb-1 block font-medium">Plan</label>
                    <select id="plan" name="plan" class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                        <option value="">System default</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected(old('plan') === $plan->id)>
                                {{ $plan->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="driver" class="mb-1 block font-medium">Database driver</label>
                    <select id="driver" name="driver" class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                        <option value="sqlite" @selected(old('driver') === 'sqlite')>sqlite</option>
                        <option value="mysql" @selected(old('driver') === 'mysql')>mysql</option>
                    </select>
                </div>

                <button type="submit"
                        class="w-full rounded bg-slate-900 dark:bg-slate-700 px-4 py-2 font-medium text-white hover:bg-slate-700">
                    Provision
                </button>
            </form>
        </div>
    </div>
@endsection
