<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Central\TenantDatabase;
use RuntimeException;
use Throwable;

final class IncompleteDatabaseException extends RuntimeException
{
    public function __construct(public readonly TenantDatabase $database, Throwable $previous)
    {
        parent::__construct('Incomplete database cleanup requires administrator attention: '.$database->id, previous: $previous);
    }
}
