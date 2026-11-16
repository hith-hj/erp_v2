<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Operational\Capital;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveCapital
{
    public function handle(User $actor, array $input): Capital
    {
        app(OperationalAccess::class)->authorize($actor, 'accounting.update-capital');
        $data = Validator::make($input, ['name' => ['required', 'string', 'max:255'], 'version' => ['required', 'integer', 'min:0']])->validate();
        try {
            return Capital::transactional(function () use ($actor, $data): Capital {
                $record = Capital::query()->where('slot', 1)->lockForUpdate()->first();
                if ($record === null) {
                    abort_unless((int) $data['version'] === 0, 409);

                    $record = new Capital(['name' => $data['name']]);
                    $record->created_by_user_id = $actor->id;
                    $record->save();

                    return $record;
                }
                $record->name = $data['name'];
                $record->saveWithVersion((int) $data['version']);

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['record' => __('Capital changed. Reload and try again.')]);
        }
    }
}
