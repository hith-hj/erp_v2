@extends('layouts.tenant')
@section('title', __('Database access'))
@section('heading', __('Database access for :name', ['name' => $managedUser->name]))
@section('subtitle', __('New grants require an active database. Existing inactive grants can be revoked. Changes apply only to this page.'))
@section('actions')
    <x-ui.button :href="route('tenant.users.show', $managedUser)" variant="secondary">{{ __('Back to user') }}</x-ui.button>
@endsection
@section('content')
    <x-ui.card>
        @if ($databases->isNotEmpty())
            <form method="POST" action="{{ route('tenant.users.databases.update', $managedUser) }}" class="space-y-4" data-confirm="{{ __('Save database grants for this page? Unchecked grants will be revoked immediately.') }}">
                @csrf @method('PUT')
                <input type="hidden" name="page" value="{{ $databases->currentPage() }}">
                @foreach ($databases as $database)
                    <input type="hidden" name="scope[]" value="{{ $database->id }}">
                    <x-ui.checkbox name="databases[]" :id="'database-'.$database->id" :value="$database->id"
                        :label="$database->name.' · '.$database->status->value"
                        :checked="in_array($database->id, old('databases', $grantedIds), true)"
                        :disabled="$database->status !== \App\Enums\DatabaseStatus::ACTIVE && ! in_array($database->id, $grantedIds, true)" />
                @endforeach
                <x-ui.button type="submit">{{ __('Save grants for this page') }}</x-ui.button>
            </form>
        @else
            <p>{{ __('No operational databases on this page.') }}</p>
        @endif
        <div class="mt-4">{{ $databases->links() }}</div>
    </x-ui.card>
@endsection
