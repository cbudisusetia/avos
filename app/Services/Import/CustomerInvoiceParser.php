<?php

namespace App\Services\Import;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Reads one Avitek customer invoice / proforma workbook (v4 template):
 * title "INVOICE" or "PROFORMA INVOICE", "Invoice No. :", "Date :", "PO No. :", "Sales Rep. :",
 * Bill To / Delivered To blocks, line table, Sub Total, PPN, Grand Total, optional "DP x%" and
 * "Balance to pay", then "Payment terms : ...".
 */
class CustomerInvoiceParser
{
    public function parse(string $path, ?string $fileName = null): array
    {
        $fileName ??= basename($path);
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        // The invoice is on the first sheet that has a title; extra sheets are scratch.
        $rows = [];
        foreach ($book->getAllSheets() as $sheet) {
            $r = $this->clean($sheet->rangeToArray('A1:L80', null, true, false, false));
            if ($this->find($r, '/^(PROFORMA\s+)?INVOICE$/i')) {
                $rows = $r;
                break;
            }
        }
        $rows = $rows ?: $this->clean($book->getSheet(0)->rangeToArray('A1:L80', null, true, false, false));
        $book->disconnectWorksheets();
        unset($book, $sheet);
        gc_collect_cycles();

        $title = $this->find($rows, '/^(PROFORMA\s+)?INVOICE$/i');
        $titleText = $title ? strtoupper($rows[$title[0]][$title[1]]) : null;
        $out = [
            'file' => $fileName,
            'title' => $titleText,
            'is_proforma' => $titleText ? str_contains($titleText, 'PROFORMA') : (bool) preg_match('/pro-?\s?inv|\bPI\b/i', $fileName),
            'cancelled' => (bool) preg_match('/cancel/i', $fileName),
            'revision' => preg_match('/\brev\s*(\d+)/i', $fileName, $m) ? (int) $m[1] : 0,
            // Some invoices were made from the PI template and still say "PI No. :".
            'number' => $this->after($rows, '/^((Proforma\s+)?(Invoice|INV)|PI)\s+No\.?\s*:?$/i') ?: $this->firstMatch($rows, '#^\d{1,3}\s*/\s*(INV|PI)-AVT\s*/\s*[IVXLC]+\s*/\s*\d{4}$#i'),
            'date' => $this->date($this->after($rows, '/^Date\s*:?$/i', true)),
            'customer_po' => $this->after($rows, '/^PO\s+No\.?\s*:?$/i'),
            'sales_rep' => $this->after($rows, '/^Sales\s+Rep\.?\s*:?$/i'),
            'bill_to' => [], 'deliver_to' => [], 'bill_attn' => null, 'deliver_attn' => null, 'bill_contact' => null,
            'lines' => [], 'subtotal' => null, 'ppn' => null, 'total' => null, 'dp_pct' => null, 'dp_amount' => null,
            'balance' => null, 'payment_terms' => null, 'signer' => null, 'warnings' => [],
        ];

        // Bill To / Delivered To
        if ($pos = $this->find($rows, '/^Bill\s+To\s*:?$/i')) {
            [$i, $bc] = $pos;
            $dc = $this->col($rows[$i], '/^Deliver(ed)?\s+To/i');
            for ($j = $i + 1; $j < min(count($rows), $i + 9); $j++) {
                $row = $rows[$j];
                $attnB = $this->col($row, '/^Attn/i');
                if ($attnB !== null) {
                    $attnD = $this->col($row, '/^Attn/i', $attnB + 1);
                    $b = $this->cells($row, $attnB + 1, $attnD ?? ($dc ?? 99));
                    $out['bill_attn'] = $b[0] ?? (preg_replace('/^Attn\.?\s*To\s*:?\s*/i', '', (string) $row[$attnB]) ?: null);
                    $out['deliver_attn'] = $attnD !== null ? ($this->cells($row, $attnD + 1, 99)[0] ?? null) : null;
                    $next = $rows[$j + 1] ?? [];
                    $out['bill_contact'] = $this->cells($next, $bc, $dc ?? 99)[0] ?? null;
                    break;
                }
                $left = $this->cells($row, $bc - 1, $dc ?? 99);
                $right = $dc !== null ? $this->cells($row, $dc - 1, 99) : [];
                if ($left) {
                    $out['bill_to'][] = implode(' ', $left);
                }
                if ($right) {
                    $out['deliver_to'][] = implode(' ', $right);
                }
            }
        }

        // Lines
        $head = null;
        foreach ($rows as $i => $r) {
            if ($this->col($r, '/^Description$/i') !== null && $this->col($r, '/^Quantity$/i') !== null) {
                $head = $i;
                break;
            }
        }
        if ($head === null) {
            $out['warnings'][] = 'Line table header not found.';

            return $out;
        }
        $h = $rows[$head];
        $c = ['no' => $this->col($h, '/^No\.?$/i') ?? 0, 'part' => $this->col($h, '/Part\s*Number/i'), 'desc' => $this->col($h, '/^Description$/i'),
            'qty' => $this->col($h, '/^Quantity$/i'), 'price' => $this->col($h, '/^Unit\s*Price$/i'), 'total' => $this->col($h, '/^Total$/i')];
        $end = count($rows);
        for ($i = $head + 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            $label = $this->text($r);
            if (preg_match('/Sub\s*Total/i', $label)) {
                $end = $i;
                break;
            }
            $no = $r[$c['no']] ?? null;
            if (is_numeric($no)) {
                $part = trim((string) ($c['part'] !== null ? ($r[$c['part']] ?? '') : ''));
                $desc = trim((string) ($r[$c['desc']] ?? ''));
                // Some rows put the whole text in the part-number column.
                if ($desc === '' && strlen($part) > 30) {
                    [$desc, $part] = [$part, ''];
                }
                $brand = null;
                if (preg_match('/^([A-Za-z][\w+]*)\s+([A-Z0-9][A-Z0-9#\-\/.]*\d[A-Z0-9#\-\/.]*)$/i', $part, $m)) {
                    [$brand, $part] = [$m[1], $m[2]]; // "Poly A9DD8AA"
                }
                if ($part !== '' && (preg_match('/\s/', $part) || ! preg_match('/\d/', $part))) {
                    $desc = trim($part.' '.$desc); // free text or a word like "Headset", not a part number
                    $part = '';
                }
                $qty = $this->num($r[$c['qty']] ?? null) ?: 1.0;
                $price = $this->num($r[$c['price']] ?? null);
                $total = $this->num($r[$c['total']] ?? null) ?? ($price !== null ? $qty * $price : null);
                $out['lines'][] = ['part_no' => $part ?: null, 'brand' => $brand, 'description' => $desc, 'qty' => $qty,
                    'unit_price' => $price ?? ($total !== null ? round($total / $qty, 2) : 0), 'line_total' => $total ?? 0];
            } elseif (($d = trim((string) ($r[$c['desc']] ?? ''))) !== '' && $out['lines']) {
                $out['lines'][count($out['lines']) - 1]['description'] .= ' '.$d;
            }
        }

        // Totals block and terms
        $inTerms = false;
        for ($i = $end; $i < count($rows); $i++) {
            $label = $this->text($rows[$i]);
            $n = $this->lastNum($rows[$i]);
            if (preg_match('/Terms\s+and\s+Conditions/i', $label)) {
                $inTerms = true;
            }
            if ($inTerms) {
                if (! $out['payment_terms'] && preg_match('/Payment\s+terms?\s*:\s*(.+)$/i', $label, $m)) {
                    $out['payment_terms'] = trim(preg_replace('/\s*Authorized By\s*$/i', '', $m[1]));
                }

                continue;
            }
            if (preg_match('/Sub\s*Total/i', $label)) {
                $out['subtotal'] = $n;
            } elseif (preg_match('/PPN/i', $label) && $out['ppn'] === null) {
                $out['ppn'] = $n;
            } elseif (preg_match('/Grand\s*Total/i', $label)) {
                $out['total'] = $n;
            } elseif ($n !== null && preg_match('/\bDP\s*(\d+(?:[.,]\d+)?)\s*%/i', $label, $m)) {
                $out['dp_pct'] = (float) str_replace(',', '.', $m[1]);
                $out['dp_amount'] = $n;
            } elseif (preg_match('/Balance\s+to\s+pay/i', $label)) {
                $out['balance'] = $n;
            }
        }
        $last = array_values(array_filter(array_map(fn ($r) => $this->text($r), array_slice($rows, $end))));
        $out['signer'] = $last ? trim(preg_replace('/Authorized By/i', '', end($last))) ?: null : null;

        // Checks
        if (! $out['title']) {
            $out['warnings'][] = 'No INVOICE / PROFORMA INVOICE title found; decided from the file name.';
        }
        if (! $out['is_proforma'] && (! $out['number'] || ! preg_match('#^\d+/INV-AVT/[IVXLC]+/\d{4}$#', $out['number']))) {
            $out['warnings'][] = 'Invoice number missing or not in the 01/INV-AVT/XII/2026 format.';
        }
        if (! $out['date']) {
            $out['warnings'][] = 'Invoice date not recognised.';
        }
        if (! $out['lines']) {
            $out['warnings'][] = 'No lines found.';
        }
        $sum = array_sum(array_column($out['lines'], 'line_total'));
        if ($out['subtotal'] !== null && abs($sum - $out['subtotal']) > 1) {
            $out['warnings'][] = 'Lines do not add up to the sub total.';
        }
        if ($out['dp_amount'] !== null) {
            $out['warnings'][] = $out['balance'] !== null && preg_match('/pelunasan|\bPL\b|final/i', $fileName)
                ? 'Settlement invoice after DP: check the amount still to be paid.'
                : 'Down payment invoice: check the amount.';
        }
        if (preg_match('#^(\d+)/#', (string) $out['number'], $m)) {
            $out['number'] = str_pad((string) (int) $m[1], 2, '0', STR_PAD_LEFT).substr($out['number'], strlen($m[1]));
        }

        return $out;
    }

    private function clean(array $rows): array
    {
        return array_map(fn ($r) => array_map(fn ($c) => is_string($c) ? (trim(preg_replace('/\s+/u', ' ', $c)) ?: null) : $c, $r), $rows);
    }

    private function find(array $rows, string $re): ?array
    {
        foreach ($rows as $i => $r) {
            if (($c = $this->col($r, $re)) !== null) {
                return [$i, $c];
            }
        }

        return null;
    }

    private function col(array $r, string $re, int $from = 0): ?int
    {
        foreach ($r as $k => $v) {
            if ($k >= $from && is_string($v) && preg_match($re, $v)) {
                return $k;
            }
        }

        return null;
    }

    private function cells(array $r, int $after, int $before): array
    {
        $out = [];
        foreach ($r as $k => $v) {
            if ($k > $after && $k < $before && $v !== null && $v !== '') {
                $out[] = (string) $v;
            }
        }

        return $out;
    }

    private function after(array $rows, string $re, bool $raw = false): mixed
    {
        if (! $pos = $this->find($rows, $re)) {
            return null;
        }
        foreach ($rows[$pos[0]] as $k => $v) {
            if ($k > $pos[1] && $v !== null && $v !== '') {
                return $raw ? $v : trim((string) $v);
            }
        }

        return null;
    }

    private function text(array $r): string
    {
        return implode(' ', array_filter(array_map(fn ($x) => is_string($x) ? $x : null, $r)));
    }

    private function lastNum(array $r): ?float
    {
        foreach (array_reverse($r) as $v) {
            if (is_int($v) || is_float($v)) {
                return round((float) $v, 2);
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
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);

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
        try {
            return Carbon::parse(str_replace(['Januari', 'Februari', 'Maret', 'Mei', 'Juni', 'Juli', 'Agustus', 'Oktober', 'Desember'], ['January', 'February', 'March', 'May', 'June', 'July', 'August', 'October', 'December'], (string) $v))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** First cell anywhere in the header area that looks like a document number. */
    private function firstMatch(array $rows, string $pattern): ?string
    {
        foreach (array_slice($rows, 0, 15) as $row) {
            foreach ($row as $c) {
                if (is_string($c) && preg_match($pattern, trim($c))) {
                    return preg_replace('/\s+/', '', trim($c));
                }
            }
        }

        return null;
    }
}
