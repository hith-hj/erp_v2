<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class PersonalNote extends OperationalModel
{
    protected $fillable = ['name', 'description', 'reminder_date', 'status', 'reminder_revision', 'recorded_revision', 'created_by_user_id'];

    protected function auditExclusions(): array
    {
        // The shared audit is visible to administrators; personal content is not.
        return [...parent::auditExclusions(), 'name', 'description', 'reminder_date'];
    }
}
