<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class Partner extends OperationalModel
{
    protected $fillable = ['name', 'code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function types(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(PartnerType::class, 'partner_partner_type');
    }

    public function details(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PartnerDetail::class);
    }
}
