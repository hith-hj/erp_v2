<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class Currency extends OperationalModel
{
    protected $fillable = ['name', 'code', 'rate_to_default'];

    protected function casts(): array
    {
        return ['rate_to_default' => 'decimal:8', 'default_slot' => 'integer'];
    }

    public function getIsDefaultAttribute(): bool
    {
        return $this->default_slot === 1;
    }
}
