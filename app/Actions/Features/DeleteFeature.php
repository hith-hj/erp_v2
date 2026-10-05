<?php

declare(strict_types=1);

namespace App\Actions\Features;

use App\Models\Central\Feature;

/**
 * Remove a catalogue entry.
 *
 * This is deliberately allowed, and the reason is worth stating: the catalogue
 * is a *documentation* surface. Grants reference a feature by its free-text key
 * and are not foreign-keyed, so a tenant may hold a grant whose catalogue row
 * no longer exists — and that grant still resolves. Refusing to delete would
 * only make the catalogue accumulate dead keys nobody can clean up.
 *
 * The row's key stays unique afterwards, so the same key can be re-declared
 * with a corrected name and spelling.
 */
final class DeleteFeature
{
    /**
     * @return string the removed key, for the confirmation message
     */
    public function handle(Feature $feature): string
    {
        $key = $feature->key;

        $feature->delete();

        return $key;
    }
}
