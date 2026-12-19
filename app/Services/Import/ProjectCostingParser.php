<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads Avitek's "AVT Project Costing 3.5" workbook: header (account, AM, terms, estimated dates, invoice numbers),
 * hardware / services / software lines with cost and selling price, sub-groups per site or customer PO,
 * and overheads (shipment, support, cost of money, misc, CB).
 */
class ProjectCostingParser
{
    public function parse(string $path, string $fileName): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sheet = null;
        foreach ($book->getWorksheetIterator() as $s) {
            if (preg_match('/project\s+costing/i', (string) $s->getCell('A1')->getValue())) {
                $sheet = $s;
                break;
            }
        }
        if (! $sheet) {
            return ['file' => $fileName, 'error' => 'No "AVT Project Costing" sheet found.', 'warnings' => ['No "AVT Project Costing" sheet found.']];
        }

        $d = ['file' => $fileName, 'warnings' => [], 'lines' => [], 'overheads' => [], 'groups' => []];
        $label = fn ($r, $col) => trim((string) $this->val($sheet, $col.$r));
        for ($r = 2; $r <= 8; $r++) {
            $a = strtolower($label($r, 'A'));
            $v = $label($r, 'D');
            match (true) {
                str_starts_with($a, 'account/project') => $d['account'] = $v,
                str_starts_with($a, 'account contact') => $d['contact'] = $v,
                str_contains($a, 'account manager') => $d['am'] = $v,
                str_starts_with($a, 'terms of payment') => $d['terms'] = $v,
                str_starts_with($a, 'note') => $d['note'] = $v,
                default => null,
            };
            $f = strtolower($label($r, 'F'));
            $h = $this->val($sheet, 'H'.$r);
            match (true) {
                str_contains($f, 'date po') => $d['po_date'] = $this->date($h),
                str_contains($f, 'date do') => $d['do_date'] = $this->date($h),
                str_contains($f, 'date bast') => $d['bast_date'] = $this->date($h),
                str_contains($f, 'final payment') => $d['final_date'] = $this->date($h),
                str_contains($f, 'invoice no') => $d['invoice_text'] = trim((string) $h),
                default => null,
            };
        }
        preg_match_all('#\d{1,3}/INV-AVT/[IVXLC]+/\d{4}#i', ($d['invoice_text'] ?? '').' '.($d['note'] ?? ''), $m);
        $d['invoice_numbers'] = array_values(array_unique(array_map(fn ($n) => preg_replace_callback('#^(\d)/#', fn ($x) => '0'.$x[1].'/', strtoupper($n)), $m[0])));

        // Account "Customer / End user" (reseller or contractor buying for its own customer).
        $parts = array_map('trim', explode('/', $d['account'] ?? ''));
        $d['customer'] = $parts[0] ?? '';
        $d['end_user'] = $parts[1] ?? null;

        $section = 'product';
        $group = null;
        $max = $sheet->getHighestDataRow();
        $inLines = false;
        for ($r = 9; $r <= $max; $r++) {
            $a = $label($r, 'A');
            $c = $label($r, 'C');
            $desc = $label($r, 'D');
            $e = $this->val($sheet, 'E'.$r);
            if (! $inLines) {
                $inLines = strcasecmp($a, 'No.') === 0;
                continue;
            }
            if (preg_match('/^hardware/i', $a)) { $section = 'product'; $group = null; continue; }
            if (preg_match('/^professional services/i', $a)) { $section = 'service'; $group = null; continue; }
            if (preg_match('/^software licen/i', $a)) { $section = 'license'; $group = null; continue; }
            if (preg_match('/^total/i', $label($r, 'F'))) { $overheadsFrom = $r + 1; break; }
            if (preg_match('/^sub\s*total/i', $label($r, 'F'))) { continue; }
            if ($a !== '' && ! is_numeric($a) && $desc === '' && ! is_numeric($e)) {
                $group = $a;
                $d['groups'][$a] = true;
                continue;
            }
            if ($desc === '' && $c === '') {
                continue;
            }
            $qty = is_numeric($e) ? (float) $e : 0;
            $cost = (float) $this->num($this->val($sheet, 'F'.$r));
            $sell = (float) $this->num($this->val($sheet, 'J'.$r));
            $sellTotal = (float) $this->num($this->val($sheet, 'K'.$r));
            if (! $sell && $sellTotal && $qty) {
                $sell = $sellTotal / $qty;
            }
            $line = [
                'group' => $group, 'section' => $section, 'brand' => $label($r, 'B') ?: null, 'part_no' => $c ?: null,
                'description' => preg_replace('/\s+\n/', "\n", $desc ?: $c), 'qty' => $qty ?: 1,
                'unit_cost' => $cost, 'unit_price' => $sell, 'supplier' => $label($r, 'M') ?: null, 'supplier_terms' => $label($r, 'N') ?: null,
            ];
            if (! $sell && $cost) {
                // Bought for the project but not sold as a line (e.g. local material): a project cost.
                $d['overheads'][] = ['category' => 'local_material', 'description' => mb_substr(strtok($line['description'], "\n"), 0, 250), 'estimate' => round($cost * ($qty ?: 1), 2)];
                continue;
            }
            if (! $sell && ! $cost) {
                $d['warnings'][] = 'Line without price skipped: '.mb_substr(strtok($line['description'], "\n"), 0, 80);
                continue;
            }
            $d['lines'][] = $line;
        }

        for ($r = $overheadsFrom ?? $max + 1; $r <= $max; $r++) {
            $text = strtolower($label($r, 'D').' '.$label($r, 'E'));
            $g = (float) $this->num($this->val($sheet, 'G'.$r));
            $cat = match (true) {
                str_contains($text, 'shipment') || str_contains($text, 'courier') => 'shipment',
                str_contains($text, 'post sales support') => 'support',
                str_contains($text, 'cost of money') => 'cost_of_money',
                str_contains($text, 'miscellaneous') => 'misc',
                str_contains($text, 'cb (subject') => 'fee',
                str_contains($text, 'sales comm') => 'commission',
                default => null,
            };
            if ($cat && $g) {
                if ($cat === 'commission') {
                    $d['commission_estimate'] = $g;
                } else {
                    $d['overheads'][] = ['category' => $cat, 'description' => mb_substr(trim(strtok($label($r, 'D') ?: $label($r, 'E'), "\n")), 0, 250), 'estimate' => $g];
                }
            }
        }

        $d['groups'] = array_keys($d['groups']);
        $d['sell_total'] = round(array_sum(array_map(fn ($l) => $l['qty'] * $l['unit_price'], $d['lines'])), 2);
        $d['cost_total'] = round(array_sum(array_map(fn ($l) => $l['qty'] * $l['unit_cost'], $d['lines'])), 2);
        $d['terms_parsed'] = $this->terms($d['terms'] ?? '');
        if (! $d['lines']) {
            $d['warnings'][] = 'No lines with a price found.';
        }
        if (($d['customer'] ?? '') === '') {
            $d['warnings'][] = 'Account/Project Name is empty.';
        }

        return $d;
    }

    /** "DP 50%; PL 50% after BAST", "30 days", "30 days after BAST" → dp_pct, trigger (do|bast), days. */
    public function terms(string $t): array
    {
        preg_match('/\bDP\s*(\d{1,3})\s*%/i', $t, $dp);
        preg_match('/(\d{1,3})\s*(days|hari)/i', $t, $days);

        return [
            'dp_pct' => isset($dp[1]) ? (int) $dp[1] : 0,
            'trigger' => preg_match('/BAST/i', $t) ? 'bast' : 'do',
            'days' => isset($days[1]) ? (int) $days[1] : 0,
        ];
    }

    private function val(Worksheet $s, string $cell): mixed
    {
        $c = $s->getCell($cell);
        try {
            return $c->getCalculatedValue();
        } catch (\Throwable) {
            return $c->getOldCalculatedValue() ?? $c->getValue();
        }
    }

    private function num(mixed $v): ?float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);

        return $s === '' ? null : (float) str_replace(',', '', $s);
    }

    private function date(mixed $v): ?string
    {
        if (is_numeric($v) && $v > 30000) {
            return ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d');
        }
        if (is_string($v) && strtotime($v)) {
            return date('Y-m-d', strtotime($v));
        }

        return null;
    }
}
