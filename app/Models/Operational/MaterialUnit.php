<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MaterialUnit extends OperationalModel
{
    protected $fillable = ['material_id', 'unit_id', 'default_unit_id', 'rate_to_default', 'default_slot'];

    protected function casts(): array
    {
        return ['default_slot' => 'integer', 'rate_to_default' => 'decimal:8'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
