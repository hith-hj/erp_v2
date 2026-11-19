<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

final class OperationalDatabaseMigration extends Model
{
    use HasUlids;

    protected $connection = 'central';

    protected $guarded = [];

    protected $hidden = ['source_snapshot'];

    protected $casts = [
        'source_snapshot' => 'encrypted:array',
        'verification' => 'array',
        'finished_at' => 'datetime',
    ];
}
