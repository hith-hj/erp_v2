<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

final class UserProfile extends Model
{
    use HasUlids;

    protected $connection = 'primary';

    protected $fillable = ['phone_number', 'phone_number_secondary', 'address'];
}
