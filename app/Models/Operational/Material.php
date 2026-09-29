<?php

declare(strict_types=1);

namespace App\Models\Operational;

/**
 * Sample operational model proving the base-class contract: ULID key, soft
 * deletes, versioning and an audit trail, all inherited from
 * {@see OperationalModel}.
 *
 * `created_by_user_id` is a logical reference to primary.users.id. No Eloquent
 * relation is declared because the target row lives in a different database
 * (Spec §1, cross-database relationships).
 */
final class Material extends OperationalModel
{
    protected $fillable = [
        'name',
        'description',
        'created_by_user_id',
    ];
}
