<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Models\Operational\MaterialBook;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssignMaterialBooks
{
    public function handle(User $actor, string $id, array $input): void
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.update');
        app(OperationalAccess::class)->authorize($actor, 'material-books.view');
        $data = Validator::make($input, ['book_ids' => ['sometimes', 'array', 'max:100'], 'book_ids.*' => ['required', 'ulid', 'distinct'],
            'version' => ['required', 'integer', 'min:1']])->validate();
        Material::transactional(function () use ($actor, $id, $data): void {
            $material = Material::query()->lockForUpdate()->findOrFail($id);
            $ids = $data['book_ids'] ?? [];
            if (MaterialBook::query()->whereKey($ids)->sharedLock()->count() !== count($ids)) {
                throw ValidationException::withMessages(['book_ids' => __('Select available material books.')]);
            }
            $material->saveWithVersion((int) $data['version']);
            $old = $material->books()->pluck('material_books.id')->all();
            $sync = [];
            foreach ($ids as $book) {
                $sync[$book] = in_array($book, $old, true) ? [] : ['id' => (string) Str::ulid()];
            }
            $material->books()->sync($sync);
            sort($old);
            sort($ids);
            if ($old !== $ids) {
                $audit = new \App\Models\Primary\ActivityLog(['action_type' => 'material_books_changed', 'actionable_type' => Material::class,
                    'actionable_id' => $id, 'operational_database_ulid' => operationalDatabase()->id, 'actor_id' => $actor->id,
                    'old_values' => ['book_ids' => $old], 'new_values' => ['book_ids' => $ids]]);
                $audit->created_at = now();
                $audit->save();
            }
        });
    }
}
