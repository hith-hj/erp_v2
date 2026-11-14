<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class PartnerType extends OperationalModel
{
    protected $fillable = ['name', 'code'];

    public function partners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Partner::class, 'partner_partner_type');
    }
}
