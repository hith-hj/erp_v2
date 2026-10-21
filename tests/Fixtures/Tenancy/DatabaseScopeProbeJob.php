<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class DatabaseScopeProbeJob implements ShouldQueue
{
    public static array $observations = [];

    public function __construct(public string $label, public bool $fail = false) {}

    public function handle(): void
    {
        self::$observations[] = [
            'label' => $this->label,
            'tenant' => tenant()?->id,
            'primary' => $this->databasePath('primary'),
            'operational' => $this->databasePath('operational'),
        ];

        if ($this->fail) {
            throw new RuntimeException('Probe job failed');
        }
    }

    private function databasePath(string $connection): ?string
    {
        try {
            return DB::connection($connection)->getDatabaseName();
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
