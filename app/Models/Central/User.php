<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

final class User extends Authenticatable
{
    use HasUlids;
    use Notifiable;

    public $incrementing = false;

    protected $keyType = 'ulid';

    /**
     * Central users live in the central registry database, never in a
     * tenant primary database.
     */
    protected $connection = 'central';

    protected $table = 'central_users';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that are hidden for serialization (e.g. arrays/JSON).
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];
}
