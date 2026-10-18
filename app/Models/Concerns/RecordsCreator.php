<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Primary\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Attribute new operational records to the authenticated tenant user.
 *
 * Explicit attribution is preserved for trusted imports and system actions.
 * Without an authenticated tenant user the nullable column stays empty.
 * This trait adds no query scope and never changes attribution on an edit.
 */
trait RecordsCreator
{
    public static function bootRecordsCreator(): void
    {
        static::creating(static function (Model $model): void {
            if ($model->getAttribute('created_by_user_id') !== null) {
                return;
            }

            $user = auth('tenant')->user();

            if ($user instanceof User) {
                $model->setAttribute('created_by_user_id', (string) $user->getAuthIdentifier());
            }
        });
    }
}
