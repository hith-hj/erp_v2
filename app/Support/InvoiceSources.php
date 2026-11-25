<?php

declare(strict_types=1);

namespace App\Support;

final class InvoiceSources
{
    public static function labels(): array
    {
        return ['system' => __('System'), 'sales-app' => __('Sales app'), 'customer-request' => __('Customer request'), 'unknown' => __('Unknown source')];
    }
}
