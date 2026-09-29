<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A row changed underneath a caller that was holding a version it expected.
 *
 * Raised by {@see \App\Models\Concerns\HasVersion::saveWithVersion()} when the
 * persisted `version` no longer matches the one the caller read.
 *
 * Thrown rather than returning `false` on purpose: in an ERP, a silently
 * rejected save reads as success to the caller, and a lost update on an amount
 * or a stock count is a data-integrity incident. Forcing every call site to
 * handle a boolean is how those get forgotten.
 */
final class StaleRecordException extends RuntimeException
{
    public static function for(string $model, string $id, int $expected, ?int $actual): self
    {
        return new self(sprintf(
            '%s [%s] changed since it was read: expected version %d, found %s.',
            $model,
            $id,
            $expected,
            $actual === null ? 'none' : (string) $actual,
        ));
    }
}
