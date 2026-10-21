<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\StaleRecordException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Optimistic locking through a monotonically increasing `version` column.
 *
 * Two users open the same record, both save, and the second silently wins.
 * That is how stock counts and invoice amounts go missing. Every write through
 * {@see saveWithVersion()} conditions the UPDATE on the expected version and
 * refuses to write when the row moved in the meantime.
 *
 * The version is bumped automatically on every save, so a plain `$model->save()`
 * still records that *something* changed — it just does not detect the conflict.
 * `saveWithVersion()` is the opt-in for records where that matters.
 */
trait HasVersion
{
    /**
     * Non-null only during a versioned save: pins the version bump and supplies
     * the compare-and-swap predicate used by performUpdate().
     */
    protected ?int $expectedVersionForSave = null;

    /**
     * Preserve Eloquent's update lifecycle, checking the affected row count
     * before firing updated (which writes the audit) or syncing model state.
     * Ordinary saves continue through the framework's implementation.
     */
    protected function performUpdate(Builder $query): bool
    {
        if ($this->expectedVersionForSave === null) {
            return parent::performUpdate($query);
        }

        if ($this->fireModelEvent('updating') === false) {
            return false;
        }

        if ($this->usesTimestamps()) {
            $this->updateTimestamps();
        }

        $this->setAttribute('version', $this->expectedVersionForSave + 1);

        $affected = $this->setKeysForSaveQuery($query)
            ->where('version', $this->expectedVersionForSave)
            ->update($this->getDirtyForUpdate());

        if ($affected !== 1) {
            throw StaleRecordException::for(
                static::class,
                (string) $this->getKey(),
                $this->expectedVersionForSave,
                $this->persistedVersion(),
            );
        }

        $this->syncChanges();
        $this->fireModelEvent('updated', false);

        return true;
    }

    public static function bootHasVersion(): void
    {
        // Closure is defined in this trait's scope, so it may touch the
        // protected expected version above on the model instance.
        static::saving(static function (Model $model): void {
            if ($model->expectedVersionForSave !== null) {
                return;
            }

            $base = $model->exists
                ? (int) $model->getOriginal('version')
                : 0;

            $model->setAttribute('version', $base + 1);
        });
    }

    /**
     * Save only if the row is still at `$expectedVersion`.
     *
     * @throws StaleRecordException when the persisted version differs
     */
    public function saveWithVersion(int $expectedVersion): static
    {
        // Reject already-stale or missing rows early. The conditional UPDATE
        // remains authoritative if another writer commits after this read.
        $this->assertVersionIs($expectedVersion);

        $this->setAttribute('version', $expectedVersion + 1);
        $this->expectedVersionForSave = $expectedVersion;

        try {
            $this->save();
        } finally {
            $this->expectedVersionForSave = null;
        }

        return $this;
    }

    /**
     * The version currently persisted, read fresh rather than trusted from the
     * in-memory model (which may predate someone else's write).
     */
    public function persistedVersion(): ?int
    {
        $value = $this->newQuery()
            ->whereKey($this->getKey())
            ->value('version');

        return $value === null ? null : (int) $value;
    }

    /**
     * @throws StaleRecordException
     */
    private function assertVersionIs(int $expectedVersion): void
    {
        $actual = $this->persistedVersion();

        if ($actual !== $expectedVersion) {
            throw StaleRecordException::for(
                static::class,
                (string) $this->getKey(),
                $expectedVersion,
                $actual,
            );
        }
    }
}
