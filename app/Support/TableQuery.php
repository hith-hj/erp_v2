<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TableQuery
{
    public static function apply(Builder $query, Request $request, array $searchable, array $sortable, string $default = 'name'): int
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in($sortable)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ]);

        if (filled($input['search'] ?? null)) {
            $query->where(function (Builder $nested) use ($input, $searchable): void {
                foreach ($searchable as $column) {
                    $nested->orWhere($column, 'like', '%'.$input['search'].'%');
                }
            });
        }

        $query->orderBy($input['sort'] ?? $default, $input['direction'] ?? 'asc')->orderBy($query->getModel()->getQualifiedKeyName());

        return (int) ($input['per_page'] ?? 25);
    }
}
