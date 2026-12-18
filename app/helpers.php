<?php

if (! function_exists('idr')) {
    /** Rupiah with Indonesian separators: Rp 31.200.000 */
    function idr(float|int|string|null $value, bool $prefix = true): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return ($prefix ? 'Rp ' : '').number_format((float) $value, 0, ',', '.');
    }
}

if (! function_exists('qty')) {
    /** Quantity without trailing zeros: 2, 1.5 */
    function qty(float|int|string|null $value): string
    {
        return $value === null ? '-' : rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
    }
}
