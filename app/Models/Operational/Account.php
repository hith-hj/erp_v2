<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Account extends OperationalModel
{
    protected $fillable = ['material_id', 'account_type_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function accountType(): BelongsTo
    {
        return $this->belongsTo(AccountType::class)->withTrashed();
    }
}
