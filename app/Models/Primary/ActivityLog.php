<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only audit trail — one row per change, never mutated, never deleted.
 *
 * Lives in the tenant's **primary** database, not in a swappable operational
 * one: audit history must outlive any single operational database, and the
 * primary database is the one record that is guaranteed to exist for a live
 * tenant.
 *
 * This model is deliberately hostile to mutation. `updating` and `deleting` are
 * blocked outright so no code path — not a controller, not a job, not a
 * future `php artisan` command — can rewrite history. A retention/pruning job
 * will be built later and will delete in a way that is explicit and auditable
 * rather than by leaving a general-purpose delete available to everything else.
 *
 * Cross-database references are logical, never foreign keys (Spec §1):
 *  - `actionable_id`          → any table, via `actionable_type`
 *  - `operational_database_ulid` → `central.tenant_databases.id`
 *  - `actor_id`               → `primary.users.id` (same database, but a logical
 *                               reference keeps the actor optional for
 *                               system/console/queue changes)
 */
final class ActivityLog extends Model
{
    use HasUlids;

    /**
     * Append-only by construction.
     *
     * `updated_at` is absent from the table and `forceFill()` is refused, so
     * neither `$model->update()` nor a mass assignment can write to a
     * historical row.
     */
    public $timestamps = false;

    protected $connection = 'primary';

    /**
     * Explicit: the default pluralisation would be `activity_logs`, which is
     * not the table the migration creates.
     */
    protected $table = 'activity_log';

    protected $fillable = [
        'action_type',
        'actionable_type',
        'actionable_id',
        'operational_database_ulid',
        'actor_id',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    protected static function booted(): void
    {
        $immutable = static function (string $operation): Closure {
            return static function (Model $model) use ($operation): void {
                throw new LogicException(sprintf(
                    'ActivityLog is append-only: %s on an existing audit row is not allowed. '
                    .'Audit history must never be rewritten.',
                    $operation,
                ));
            };
        };

        self::updating($immutable('updating'));
        self::deleting($immutable('deleting'));
    }
}
