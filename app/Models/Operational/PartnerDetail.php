<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class PartnerDetail extends OperationalModel
{
    protected $table = 'partner_details';

    protected $fillable = ['first_name', 'last_name', 'email', 'phone', 'address', 'tax_number', 'notes'];

    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
