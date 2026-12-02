<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Central\User;
use Illuminate\Cache\DatabaseLock;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

final class CentralAdminCreateCommand extends Command
{
    protected $signature = 'central:admin:create
        {email : Email address of the central admin}
        {--password= : Password for the central admin}';

    protected $description = 'Create the first central admin account';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->info('A central admin already exists.');

            return self::SUCCESS;
        }

        $email = (string) $this->argument('email');
        $validator = Validator::make(['email' => $email], ['email' => 'required|email|max:255']);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $password = $this->option('password');

        if ($password === null && ! $this->input->hasParameterOption('--password', true)) {
            $password = $this->secret('Central admin password', false);
        }

        if (! is_string($password) || $password === '') {
            $this->error('A central admin password is required.');

            return self::INVALID;
        }

        $hash = Hash::make($password);
        $lock = new DatabaseLock((new User)->getConnection(), 'cache_locks', 'central:admin:create', 30);

        try {
            $created = $lock->block(5, function () use ($email, $hash): bool {
                if (User::query()->exists()) {
                    return false;
                }

                User::query()->create([
                    'name' => 'Central Admin',
                    'email' => $email,
                    'password' => $hash,
                ]);

                return true;
            });
        } catch (LockTimeoutException) {
            $this->error('Another central admin creation is in progress. Try again.');

            return self::FAILURE;
        }

        $this->info($created ? "Created central admin {$email}." : 'A central admin already exists.');

        return self::SUCCESS;
    }
}
