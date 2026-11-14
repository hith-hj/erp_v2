<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class Unit extends OperationalModel
{
    protected $fillable = ['name', 'code'];

    public function materialUnits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MaterialUnit::class);
    }
}
