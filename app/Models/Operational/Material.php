<?php

declare(strict_types=1);

namespace App\Models\Operational;

/**
 * Sample operational model proving the base-class contract: ULID key, soft
 * deletes, versioning and an audit trail, all inherited from
 * {@see OperationalModel}.
 *
 * `created_by_user_id` is a logical reference to primary.users.id. No Eloquent
 * relation is declared because the target row lives in a different database
 * (Spec §1, cross-database relationships).
 */
final class Material extends OperationalModel
{
    protected $fillable = [
        'name',
        'description',
        'type',
        'is_active',
        'parent_id',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function books(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(MaterialBook::class, 'material_book_material');
    }

    public function defaultUnitMapping(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MaterialUnit::class)->where('default_slot', 1);
    }

    public function unitMappings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MaterialUnit::class);
    }
}
