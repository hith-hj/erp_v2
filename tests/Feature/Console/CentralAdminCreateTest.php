<?php

declare(strict_types=1);

use App\Models\Central\User;
use Illuminate\Support\Facades\Hash;

it('creates the first central admin and skips subsequent requests', function (bool $usePasswordOption) {
    $email = 'first-admin@example.com';
    $password = 'test-only-password';
    $arguments = ['email' => $email];

    if ($usePasswordOption) {
        $arguments['--password'] = $password;
    }

    $command = $this->artisan('central:admin:create', $arguments);

    if (! $usePasswordOption) {
        $command->expectsQuestion('Central admin password', $password);
    }

    $command
        ->expectsOutput("Created central admin {$email}.")
        ->assertSuccessful()
        ->run();

    $admin = User::query()->sole();

    expect($admin->email)->toBe($email)
        ->and(Hash::check($password, $admin->password))->toBeTrue();

    $this->artisan('central:admin:create', [
        'email' => 'other-admin@example.com',
        '--password' => '',
    ])
        ->expectsOutput('A central admin already exists.')
        ->assertSuccessful();

    expect(User::query()->sole()->getAttributes())->toBe($admin->getAttributes());
})->with([
    'hidden prompt' => false,
    'password option' => true,
]);

it('rejects a password option without a value when there is no central admin', function () {
    $this->artisan('central:admin:create', ['email' => 'first-admin@example.com', '--password' => null])
        ->expectsOutput('A central admin password is required.')
        ->assertExitCode(2);

    expect(User::query()->exists())->toBeFalse();
});
