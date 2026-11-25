<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class CustomerRequestLine extends OperationalModel
{
    protected $fillable = ['customer_request_id', 'material_id', 'unit_id', 'quantity', 'created_by_user_id'];
}
