<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class ManufacturingRecipe extends OperationalModel
{
    protected $fillable = ['name', 'material_id', 'unit_id', 'output_quantity', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Create a new recipe revision instead of changing a recipe.'));
        self::restoring(fn () => throw new LogicException('Create a new recipe revision.'));
    }

    public function components(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ManufacturingComponent::class, 'recipe_id');
    }

    public function material(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function unit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }
}
