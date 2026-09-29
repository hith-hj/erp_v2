<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\StaleRecordException;
use Illuminate\Database\Eloquent\Model;

/**
 * Optimistic locking through a monotonically increasing `version` column.
 *
 * Two users open the same record, both save, and the second silently wins.
 * That is how stock counts and invoice amounts go missing. Every write through
 * {@see saveWithVersion()} instead re-reads the persisted version and refuses
 * to write when the row moved in the meantime.
 *
 * The version is bumped automatically on every save, so a plain `$model->save()`
 * still records that *something* changed — it just does not detect the conflict.
 * `saveWithVersion()` is the opt-in for records where that matters.
 */
trait HasVersion
{
    /**
     * Set by {@see saveWithVersion()} so the automatic bump does not overwrite
     * the version that method already computed against a freshly read value.
     */
    protected bool $versionIsPinned = false;

    public static function bootHasVersion(): void
    {
        // Closure is defined in this trait's scope, so it may touch the
        // protected flag above on the model instance.
        static::saving(static function (Model $model): void {
            if ($model->versionIsPinned) {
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
        $this->assertVersionIs($expectedVersion);

        $this->setAttribute('version', $expectedVersion + 1);
        $this->versionIsPinned = true;

        try {
            $this->save();
        } finally {
            $this->versionIsPinned = false;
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
