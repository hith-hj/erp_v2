<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class SetupTelescope extends Command
{
    protected $signature = 'telescope:setup';

    protected $description = 'Create and migrate the dedicated Telescope SQLite database';

    public function handle(): int
    {
        $database = config('database.connections.telescope.database');
        File::ensureDirectoryExists(dirname($database));

        if (! is_file($database) && ! touch($database)) {
            $this->error('Could not create the Telescope SQLite database.');

            return self::FAILURE;
        }

        return $this->call('migrate', [
            '--database' => 'telescope',
            '--realpath' => true,
            '--path' => [base_path('vendor/laravel/telescope/database/migrations')],
            '--force' => true,
        ]);
    }
}
