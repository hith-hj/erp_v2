<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

final class TenantSetting extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'primary';

    protected $table = 'tenant_settings';

    protected $fillable = [
        'key',
        'value',
    ];

    protected $casts = [
        'value' => 'string',
    ];
}
