<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Models\Primary\User;
use App\Support\CsvDownload;
use Generator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UserCatalogueExport
{
    public static function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', 'in:active,suspended,deleted']];
    }

    public function download(User $actor, array $input): StreamedResponse
    {
        Gate::forUser($actor->fresh())->authorize('manage-users');
        Gate::forUser($actor->fresh())->authorize('users.export');
        $filters = Validator::make($input, self::rules())->validate();
        $query = User::query()->with(['roles', 'profile'])->withCount('databases');
        if (($filters['status'] ?? '') === 'deleted') {
            $query->onlyTrashed();
        } elseif (in_array($filters['status'] ?? '', ['active', 'suspended'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')));
        $rows = (function () use ($query): Generator {
            foreach ($query->orderBy('id')->lazy(250) as $user) {
                yield [$user->id, $user->name, $user->email, $user->trashed() ? 'deleted' : ($user->is_active ? 'active' : 'suspended'),
                    $user->roles->pluck('name')->sort()->join('|'), $user->databases_count,
                    $user->profile?->phone_number, $user->profile?->phone_number_secondary, $user->profile?->address];
            }
        })();

        return CsvDownload::make('users.csv', ['ID', 'Name', 'Email', 'Status', 'Roles', 'Database grants', 'Phone', 'Secondary phone', 'Address'], $rows);
    }
}
