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

if (! function_exists('terbilang')) {
    /** Indonesian amount in words for kuitansi: 1250000 => "satu juta dua ratus lima puluh ribu" */
    function terbilang(float|int $n): string
    {
        $n = (int) round(abs($n));
        $w = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        $f = function (int $n) use (&$f, $w): string {
            return match (true) {
                $n < 12 => $w[$n],
                $n < 20 => $f($n - 10).' belas',
                $n < 100 => $f(intdiv($n, 10)).' puluh '.$f($n % 10),
                $n < 200 => 'seratus '.$f($n - 100),
                $n < 1000 => $f(intdiv($n, 100)).' ratus '.$f($n % 100),
                $n < 2000 => 'seribu '.$f($n - 1000),
                $n < 1000000 => $f(intdiv($n, 1000)).' ribu '.$f($n % 1000),
                $n < 1000000000 => $f(intdiv($n, 1000000)).' juta '.$f($n % 1000000),
                $n < 1000000000000 => $f(intdiv($n, 1000000000)).' miliar '.$f($n % 1000000000),
                default => $f(intdiv($n, 1000000000000)).' triliun '.$f($n % 1000000000000),
            };
        };

        return $n === 0 ? 'nol' : trim(preg_replace('/\s+/', ' ', $f($n)));
    }
}
