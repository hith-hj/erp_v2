<?php

declare(strict_types=1);

namespace App\Models\Operational;

use App\Events\OperationalRecordChanged;
use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\RecordsCreator;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Base class for every tenant business record.
 *
 * Everything an ERP table needs is decided here once, rather than per model:
 *
 *  - **ULID primary key** — sortable, non-enumerable, and safe to generate on
 *    the client without a round trip. Identifiers are never sequential, so one
 *    tenant cannot infer another's volume or another's ids.
 *  - **Soft deletes** — entries are reversed and corrected, never destroyed.
 *    History has to stay reconstructable.
 *  - **Optimistic locking** — a `version` column plus
 *    {@see HasVersion::saveWithVersion()}, so two people editing the same row
 *    cannot silently overwrite each other.
 *  - **Audit trail** — every change lands in the tenant's append-only
 *    `activity_log` on the primary connection.
 *  - **Creator attribution** — new records capture the authenticated tenant
 *    user's identifier unless trusted code supplied an explicit creator.
 *  - **Bound to the `operational` connection** — configured per request by
 *    {@see \App\Services\Database\TenantConnectionManager}. Never rely on the
 *    default connection here.
 *
 * Every operational table must include `deleted_at`, `version`, and a nullable
 * `created_by_user_id` ULID column. Creator attribution is a logical reference
 * to primary.users and imposes no record visibility restriction.
 */
abstract class OperationalModel extends Model
{
    use AuditsActivity;
    use HasFactory;
    use HasUlids;
    use HasVersion;
    use RecordsCreator;
    use SoftDeletes;

    protected $connection = 'operational';

    /**
     * Run a write so that the business row and its audit row move together.
     *
     * Plain `$model->save()` still writes the audit row, but nothing then stops
     * the *operational* transaction from failing afterwards and leaving an
     * orphan audit entry. Wrapping the work here keeps the two steps adjacent,
     * which is the guarantee {@see AuditsActivity} documents.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $work
     * @return TReturn
     */
    final public static function transactional(callable $work): mixed
    {
        return DB::connection((new static())->getConnectionName())
            ->transaction($work);
    }

    /**
     * Announce a persisted change to domain listeners.
     *
     * Fires *after* the model is written and *outside* the audit path, so
     * listeners (cache invalidation, projections, notifications) can never block
     * a save the way a failed audit row deliberately does. Anything that must
     * be transactional belongs in the audit trait, not here.
     */
    final public static function bootOperationalModel(): void
    {
        $announce = static function (self $model, string $action): void {
            Event::dispatch(new OperationalRecordChanged($model, $action, $model->getChanges()));
        };

        static::created(static fn (self $model) => $announce($model, 'created'));
        static::updated(static fn (self $model) => $announce($model, 'updated'));
        static::deleted(static fn (self $model) => $announce($model, 'deleted'));
        static::restored(static fn (self $model) => $announce($model, 'restored'));
    }
}
