<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Models\Central\TenantDatabase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class TenantDatabaseFileManager
{
    public function __construct(private Filesystem $files) {}

    public function ensureSqliteFile(TenantDatabase $database, string $tenantId): string
    {
        $this->assertSafeIdentifier($tenantId);
        $this->assertSafeIdentifier((string) $database->id);

        $root = (string) config('tenancy.storage_path', storage_path('app/tenants'));
        $directory = $root.DIRECTORY_SEPARATOR.$tenantId;
        $path = $directory.DIRECTORY_SEPARATOR.$database->id.'.sqlite';

        $this->files->ensureDirectoryExists($directory);
        $this->files->put($path, '');

        return $path;
    }

    private function assertSafeIdentifier(string $value): void
    {
        if (! Str::isUlid($value)) {
            throw new InvalidArgumentException('Tenant database paths must use ULID identifiers.');
        }
    }
}
