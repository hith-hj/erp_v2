<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A plan or subscription operation that cannot be performed.
 *
 * Distinct from {@see PlanLimitExceededException}, which means "the tenant is
 * within its rights but has used them up". This one means the request itself
 * is not satisfiable — no subscription to extend, an unknown limit key, a
 * template that would inherit from itself.
 */
final class PlanException extends RuntimeException {}
