<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class Inventory extends OperationalModel
{
    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_slot' => 'integer'];
    }

    public function getIsDefaultAttribute(): bool
    {
        return $this->default_slot === 1;
    }
}
