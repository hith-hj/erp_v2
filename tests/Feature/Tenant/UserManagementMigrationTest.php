<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('recreates the direct permissions table without changing accounts or database grants', function () {
    $migration = require database_path('migrations/primary/2026_10_21_000009_create_permission_user_table.php');
    DB::usingConnection('primary', fn () => $migration->down());
    expect(Schema::connection('primary')->hasColumn('users', 'is_active'))->toBeTrue()
        ->and(Schema::connection('primary')->hasColumn('users', 'deleted_at'))->toBeTrue()
        ->and(Schema::connection('primary')->hasTable('permission_user'))->toBeFalse();
    $userId = (string) Str::ulid();
    DB::connection('primary')->table('users')->insert([
        'id' => $userId, 'name' => 'Existing employee', 'email' => 'existing@example.test',
        'password' => 'unchanged-existing-hash', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $databaseId = (string) Str::ulid();
    DB::connection('primary')->table('user_database_access')->insert([
        'id' => (string) Str::ulid(), 'user_id' => $userId, 'tenant_database_id' => $databaseId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::usingConnection('primary', fn () => $migration->up());
    expect(Schema::connection('primary')->hasTable('permission_user'))->toBeTrue();
    $user = App\Models\Primary\User::findOrFail($userId);
    expect($user->is_active)->toBeTrue()->and($user->deleted_at)->toBeNull()
        ->and($user->password)->toBe('unchanged-existing-hash')
        ->and($user->databases()->pluck('tenant_database_id')->all())->toBe([$databaseId])
        ->and($user->permissions()->count())->toBe(0);
});
