<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Feedback extends Model
{
    use HasUlids;

    public const STATUSES = ['open', 'in-progress', 'resolved', 'dismissed'];

    protected $connection = 'central';

    protected $table = 'feedback';

    protected $fillable = ['tenant_id', 'reporter_id', 'reporter_name', 'reporter_email', 'kind', 'subject', 'description', 'status'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
