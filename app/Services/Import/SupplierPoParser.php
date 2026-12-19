<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Illuminate\Support\Carbon;

/**
 * Reads one Avitek supplier PO workbook (the v4 "PURCHASE ORDER" template)
 * into a plain array. Labels are found by text, so small layout shifts between
 * files do not matter. Anything doubtful goes into "warnings".
 */
class SupplierPoParser
{
    public function parse(string $path, ?string $fileName = null): array
    {
        $fileName ??= basename($path);
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $rows = $book->getSheet(0)->toArray(null, true, false, false); // calculated values, raw numbers
        // Free the workbook now: a folder of hundreds of files must fit in shared-hosting memory.
        $book->disconnectWorksheets();
        unset($book);
        gc_collect_cycles();
        $rows = array_map(fn ($r) => array_map(fn ($c) => is_string($c) ? trim(preg_replace('/\s+/u', ' ', $c)) : $c, $r), $rows);

        $out = [
            'file' => $fileName,
            'supplier_code' => $this->supplierCode($fileName),
            'revision' => preg_match('/\brev\s*(\d+)/i', $fileName, $m) ? (int) $m[1] : 0,
            'cancelled' => (bool) preg_match('/cancel/i', $fileName),
            'drop_ship_hint' => (bool) preg_match('/\b(DS|DropS)\b/i', $fileName),
            'number' => null, 'date' => null, 'quote_no' => null, 'deal_id' => null,
            'supplier_name' => null, 'supplier_address' => [], 'supplier_attn' => null, 'supplier_contact' => null,
            'deliver_to' => [], 'deliver_attn' => null, 'is_drop_ship' => false,
            'lines' => [], 'subtotal' => null, 'ppn' => null, 'total' => null,
            'payment_terms' => null, 'terms' => [], 'signer' => null, 'warnings' => [],
        ];

        $out['number'] = $this->valueAfter($rows, '/^PO No\.?\s*:?$/i');
        $out['quote_no'] = $this->valueAfter($rows, '/^Quote No\.?\s*:?$/i') ?: null;
        $out['date'] = $this->date($this->valueAfter($rows, '/^Date\s*:?$/i', raw: true));

        // Supplier ("To:") and delivery ("Deliver To:") blocks.
        foreach ($rows as $i => $r) {
            $toCol = $this->findCol($r, '/^To\s*:$/i');
            $delCol = $this->findCol($r, '/^Deliver To/i');
            if ($toCol === null || $delCol === null) {
                continue;
            }
            $out['is_drop_ship'] = (bool) preg_match('/drop\s*ship/i', (string) $r[$delCol]);
            for ($j = $i + 1; $j < count($rows) && $j < $i + 8; $j++) {
                $row = $rows[$j];
                if ($this->findCol($row, '/^Attn/i') !== null) {
                    $attn = $this->cellsAfter($row, $this->findCol($row, '/^Attn/i'), $delCol);
                    $out['supplier_attn'] = $attn[0] ?? null;
                    $out['deliver_attn'] = $this->firstAfter($row, $delCol) ?? null;
                    $next = $rows[$j + 1] ?? [];
                    $out['supplier_contact'] = $this->cellsAfter($next, 0, $delCol)[0] ?? null;
                    break;
                }
                if (($row[0] ?? null) !== null && $row[0] !== '') {
                    $out['supplier_address'][] = (string) $row[0];
                }
                $d = $this->firstAfter($row, $delCol - 1);
                if ($d !== null) {
                    $out['deliver_to'][] = (string) $d;
                }
            }
            break;
        }
        $out['supplier_name'] = array_shift($out['supplier_address']);
        $deliverName = $out['deliver_to'][0] ?? '';
        if (! $out['is_drop_ship'] && $deliverName !== '' && ! preg_match('/avion|avitek/i', $deliverName)) {
            $out['is_drop_ship'] = true;
        }
        if ($out['drop_ship_hint'] && ! $out['is_drop_ship']) {
            $out['warnings'][] = 'File name says drop ship but the delivery address is Avitek.';
        }

        // Line table.
        $head = null;
        foreach ($rows as $i => $r) {
            if ($this->findCol($r, '/^Description$/i') !== null && $this->findCol($r, '/^Quantity$/i') !== null) {
                $head = $i;
                break;
            }
        }
        if ($head === null) {
            $out['warnings'][] = 'Line table header not found.';

            return $out;
        }
        $h = $rows[$head];
        $c = [
            'no' => $this->findCol($h, '/^No\.?$/i') ?? 0,
            'part' => $this->findCol($h, '/Part Number/i'),
            'desc' => $this->findCol($h, '/^Description$/i'),
            'qty' => $this->findCol($h, '/^Quantity$/i'),
            'price' => $this->findCol($h, '/^Unit Price$/i'),
            'total' => $this->findCol($h, '/^Total$/i'),
        ];
        $brandInPart = (bool) preg_match('/Brand/i', (string) ($h[$c['part']] ?? ''));
        for ($i = $head + 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            $label = implode(' ', array_filter(array_map(fn ($x) => is_string($x) ? $x : '', $r)));
            if (preg_match('/Sub\s*Total/i', $label)) {
                $out['subtotal'] = $this->num($this->numberIn($r));
                $out['ppn'] = $this->num($this->numberIn($rows[$i + 1] ?? []));
                $out['total'] = $this->num($this->numberIn($rows[$i + 2] ?? []));
                if (preg_match('/Deal ID\s*:?\s*([\w-]+)/i', implode(' ', array_map('strval', array_merge($rows[$i + 1] ?? [], $rows[$i + 2] ?? [], $r))), $m)) {
                    $out['deal_id'] = $m[1];
                }
                $tail = array_slice($rows, $i + 1);
                break;
            }
            $no = $r[$c['no']] ?? null;
            $desc = (string) ($r[$c['desc']] ?? '');
            if (is_numeric($no)) {
                $part = trim((string) ($c['part'] !== null ? ($r[$c['part']] ?? '') : ''));
                $brand = null;
                if ($brandInPart && preg_match('/^(\S+)\s+(\S+)$/', $part, $m)) {
                    [$brand, $part] = [$m[1], $m[2]];
                }
                $qty = $this->num($r[$c['qty']] ?? null);
                $price = $this->num($r[$c['price']] ?? null);
                $out['lines'][] = ['part_no' => $part ?: null, 'brand' => $brand, 'description' => $desc, 'qty' => $qty, 'unit_cost' => $price,
                    'line_total' => $this->num($r[$c['total']] ?? null) ?? ($qty * $price)];
            } elseif ($desc !== '' && $out['lines']) {
                $out['lines'][count($out['lines']) - 1]['description'] .= ' '.$desc; // wrapped description
            }
        }

        foreach ($tail ?? [] as $r) {
            $text = implode(' ', array_filter(array_map(fn ($x) => is_string($x) ? $x : '', $r)));
            if (str_starts_with($text, '-')) {
                $out['terms'][] = ltrim($text, '- ');
                if (preg_match('/Terms of Payment\s*:?\s*(.+)$/i', $text, $m)) {
                    $out['payment_terms'] = trim($m[1]);
                }
                if (! $out['deal_id'] && preg_match('/Deal ID\s*:?\s*([\w-]+)/i', $text, $m)) {
                    $out['deal_id'] = $m[1];
                }
            }
        }
        $last = array_filter(array_map(fn ($r) => implode(' ', array_filter(array_map(fn ($x) => is_string($x) ? $x : '', $r))), $tail ?? []));
        $out['signer'] = $last ? trim(preg_replace('/Authorized By/i', '', end($last))) ?: null : null;

        // Checks.
        if (! $out['number'] || ! preg_match('#^\d+/PO-AVT/[IVXLC]+/\d{4}$#', $out['number'])) {
            $out['warnings'][] = 'PO number missing or not in the 01/PO-AVT/XII/2026 format.';
        }
        if (! $out['date']) {
            $out['warnings'][] = 'PO date not recognised.';
        }
        if (! $out['lines']) {
            $out['warnings'][] = 'No lines found.';
        }
        $sum = array_sum(array_column($out['lines'], 'line_total'));
        if ($out['subtotal'] !== null && abs($sum - $out['subtotal']) > 1) {
            $out['warnings'][] = 'Lines do not add up to the sub total.';
        }
        foreach ($out['lines'] as $l) {
            if (! $l['qty'] || $l['unit_cost'] === null) {
                $out['warnings'][] = 'A line has no quantity or price.';
                break;
            }
        }
        $out['is_service'] = $out['lines'] && collect($out['lines'])->every(fn ($l) => ! $l['part_no'] && self::looksLikeService($l['description']));
        if (preg_match('/PO-X+/i', $fileName) && $out['number'] && preg_match('#^\d+/#', $out['number'])) {
            $out['warnings'][] = 'File name says PO-XX but the file has a PO number.';
        }

        return $out;
    }

    public static function looksLikeService(?string $desc): bool
    {
        return (bool) preg_match('/poly\s*\+|partner\s+poly|\bcare\b|warranty|garansi|support|maintenance|jasa|instal|setting|seting|configur|konfigur|service|training|pulling/i', (string) $desc);
    }

    private function supplierCode(string $file): ?string
    {
        return preg_match('/^([A-Z]{2,5})\s+PO\b/', $file, $m) ? $m[1] : null;
    }

    private function findCol(array $r, string $re): ?int
    {
        foreach ($r as $k => $v) {
            if (is_string($v) && preg_match($re, $v)) {
                return $k;
            }
        }

        return null;
    }

    private function firstAfter(array $r, int $col): mixed
    {
        foreach ($r as $k => $v) {
            if ($k > $col && $v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    private function cellsAfter(array $r, int $from, int $before): array
    {
        $out = [];
        foreach ($r as $k => $v) {
            if ($k > $from && $k < $before && $v !== null && $v !== '') {
                $out[] = (string) $v;
            }
        }

        return $out;
    }

    private function valueAfter(array $rows, string $re, bool $raw = false): mixed
    {
        foreach ($rows as $r) {
            $col = $this->findCol($r, $re);
            if ($col !== null) {
                $v = $this->firstAfter($r, $col);

                return $raw ? $v : ($v === null ? null : trim((string) $v));
            }
        }

        return null;
    }

    private function numberIn(array $r): mixed
    {
        foreach (array_reverse($r) as $v) {
            if (is_numeric($v)) {
                return $v;
            }
        }

        return null;
    }

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return round((float) $v, 2);
        }
        $s = preg_replace('/[^\d.,-]/', '', (string) $v);

        return $s === '' ? null : round((float) str_replace(',', '', $s), 2);
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v))->toDateString();
        }
        $s = str_replace(['Januari', 'Februari', 'Maret', 'Mei', 'Juni', 'Juli', 'Agustus', 'Oktober', 'Desember'], ['January', 'February', 'March', 'May', 'June', 'July', 'August', 'October', 'December'], (string) $v);
        foreach (['j F Y', 'd F Y', 'j-F-y', 'd-F-y', 'j-M-y', 'd-M-y', 'j M Y', 'd/m/Y', 'Y-m-d'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $s);
                if ($d && $d->format($f) === $s || $d) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }
        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
