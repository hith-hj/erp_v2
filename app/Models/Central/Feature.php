<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The catalogue of things a plan can grant a tenant.
 *
 * Grants reference features by `key` (a free-text string), not by foreign key,
 * so a feature can be granted or extended without a row existing here first.
 * This table is documentation and a validation surface, not a hard dependency —
 * deleting a row must not invalidate live subscriptions.
 */
final class Feature extends Model
{
    use HasFactory;
    use HasUlids;

    protected $connection = 'central';

    protected $fillable = [
        'key',
        'name',
        'description',
        'type',
    ];

    protected $attributes = [
        'type' => 'bool',
    ];

    /**
     * Look a feature up by its grant key.
     *
     * This is how a caller resolves a free-text feature key to a real
     * catalogue entry; absence is normal rather than exceptional, since grants
     * may outlive the catalogue row.
     */
    public static function findByKey(string $key): ?self
    {
        return self::query()->where('key', $key)->first();
    }

    /**
     * Catalogue entries of one type (`bool`, `limit`, `quota`).
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }
}
