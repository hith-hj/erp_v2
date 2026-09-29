<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Primary\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Record every create / update / delete of a model in the tenant's
 * {@see ActivityLog}.
 *
 * ## Why the audit is written inside the business transaction
 *
 * The audited record and the audit row live on two different connections
 * (`operational` and `primary`), so there is no distributed transaction to be
 * had. The ordering used here is deliberate:
 *
 *  1. the business row is written, uncommitted;
 *  2. the audit row is written and committed on `primary`;
 *  3. the business transaction commits.
 *
 * A failure at step 2 throws out of `$model->save()`, rolling the business
 * transaction back — the change never lands without a matching audit row. A
 * failure at step 3 leaves an **orphan audit row**: history describing a change
 * that did not happen.
 *
 * That asymmetry is intentional. Over-auditing is a cosmetic wart; an ERP
 * change that silently persisted with no audit trail is a data-integrity
 * incident. {@see \App\Models\Operational\OperationalModel::transactional()} is
 * how a caller keeps steps 1-3 together.
 *
 * ## When nothing is recorded
 * Auditing is skipped when no tenant is resolved — seeders, `migrate`, and
 * central console commands are provisioning operations, not tenant activity.
 */
trait AuditsActivity
{
    protected bool $auditingEnabled = true;

    /**
     * Attribute names never written to the audit payload — secrets, or columns
     * too large to be worth snapshotting.
     *
     * @var array<int, string>
     */
    protected array $auditExcluded = [];

    /**
     * Columns that change on every write and would drown the log in noise:
     * `version` is bumped by {@see HasVersion} on every save, and the
     * timestamps move with it. Recorded by neither side of the diff.
     *
     * @var array<int, string>
     */
    protected array $auditIgnored = ['version', 'updated_at', 'created_at'];

    /**
     * Append one audit row. Never swallows an exception: audit failures are
     * meant to block the write, not to be quietly dropped.
     */
    protected function recordAudit(string $actionType): void
    {
        if (! $this->shouldAudit()) {
            return;
        }

        [$old, $new] = $this->auditDiff($actionType);

        $activity = new ActivityLog();
        $activity->forceFill([
            'action_type' => $actionType,
            'actionable_type' => $this->getMorphClass(),
            'actionable_id' => (string) $this->getKey(),
            'operational_database_ulid' => $this->auditOperationalDatabaseUlid(),
            'actor_id' => $this->auditActorId(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            // The model is append-only, so `$timestamps = false` and Eloquent
            // will not populate this for us — and the column is NOT NULL.
            'created_at' => now(),
        ]);

        // Its own transaction, so the audit row is durable the moment it is
        // written, independent of the caller's operational transaction.
        DB::connection($activity->getConnectionName())->transaction(
            static fn () => $activity->save(),
        );
    }

    /**
     * Which operational database the change was made on.
     *
     * From the resolved context on the normal request/job path; falls back to
     * the tenant's default operational database so a console or queued write
     * is still attributable rather than anonymous.
     */
    protected function auditOperationalDatabaseUlid(): ?string
    {
        $selected = operationalDatabase();

        if ($selected !== null) {
            return (string) $selected->id;
        }

        $default = tenant()?->defaultOperationalDatabase();

        return $default === null ? null : (string) $default->id;
    }

    /**
     * The authenticated tenant user, or null for system/console/queue writes.
     */
    protected function auditActorId(): ?string
    {
        $id = request()->user('tenant')?->getAuthIdentifier();

        return $id === null ? null : (string) $id;
    }

    protected function shouldAudit(): bool
    {
        return $this->auditingEnabled && tenant() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function auditExclusions(): array
    {
        return array_merge($this->auditExcluded, $this->auditIgnored);
    }

    /**
     * Only the columns that actually moved, so the log stays readable and does
     * not re-snapshot every column on every save.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function auditDiff(string $actionType): array
    {
        $excluded = $this->auditExclusions();

        if ($actionType === 'created') {
            return [[], Arr::except($this->auditableValues($this->getAttributes()), $excluded)];
        }

        if ($actionType === 'deleted') {
            return [Arr::except($this->auditableValues($this->getOriginal()), $excluded), []];
        }

        if ($actionType === 'restored') {
            return [[], ['deleted_at' => $this->getAttribute('deleted_at')]];
        }

        $changed = array_values(array_diff(
            array_keys($this->getChanges()),
            $excluded,
        ));

        $old = [];
        $new = [];

        foreach ($changed as $key) {
            $old[$key] = $this->getOriginal($key);
            $new[$key] = $this->getAttribute($key);
        }

        return [$old, $new];
    }

    /**
     * Strip values that must never reach the audit payload.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function auditableValues(array $values): array
    {
        unset($values['password'], $values['remember_token'], $values['payload']);

        return $values;
    }

    public static function bootAuditsActivity(): void
    {
        static::created(static fn (Model $model) => $model->recordAudit('created'));
        static::updated(static fn (Model $model) => $model->recordAudit('updated'));
        static::deleted(static fn (Model $model) => $model->recordAudit('deleted'));
        static::restored(static fn (Model $model) => $model->recordAudit('restored'));
    }

    /**
     * Turn auditing off for one instance — bulk maintenance, backfills, or a
     * repair that would otherwise write thousands of meaningless rows.
     */
    public function withoutAuditing(bool $withoutAuditing = true): static
    {
        $this->auditingEnabled = ! $withoutAuditing;

        return $this;
    }
}
