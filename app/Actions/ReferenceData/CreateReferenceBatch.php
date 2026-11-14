<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceResource;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataAccess;
use Illuminate\Support\Facades\Validator;

final class CreateReferenceBatch
{
    public function handle(User $actor, ReferenceResource $resource, array $rows): void
    {
        app(ReferenceDataAccess::class)->authorize($actor, $resource->value.'.create');
        abort_if($resource === ReferenceResource::CURRENCIES, 403);
        Validator::make(['rows' => $rows], ['rows' => ['required', 'array', 'list', 'min:1', 'max:25']])->validate();
        ($resource->model())::transactional(function () use ($actor, $resource, $rows): void {
            foreach ($rows as $row) {
                app(SaveReferenceRecord::class)->handle($actor, $resource, $row);
            }
        });
    }
}
