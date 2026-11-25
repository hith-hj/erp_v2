<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

final class NotificationEvent extends Model
{
    use HasUlids;

    protected $connection = 'operational';

    protected $guarded = [];
}
