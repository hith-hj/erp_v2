<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Operational model — always bound to the dynamic `operational` connection
 * (configured per request by OperationalDatabaseManager for the currently
 * selected data-source). Never rely on the default connection here.
 */
final class Material extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'operational';

    protected $table = 'materials';

    protected $fillable = [
        'name',
        'description',
        'created_by_user_id',
    ];

    // `created_by_user_id` is a logical reference to primary.users.id.
    // No Eloquent relation is declared because the target row lives in a
    // different database (Spec §1, cross-database relationships).
}
