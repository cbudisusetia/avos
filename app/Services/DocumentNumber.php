<?php

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Avitek document numbering.
 *
 *   {no}/{TYPE}-AVT/{roman month}/{year}   e.g. 21/PO-AVT/XII/2026
 *   running number restarts every month per type, starts at 01 (2-digit padding).
 *
 *   PRJ-{YY}{MM}-{NNN}                      e.g. PRJ-2612-014
 *   3-digit number runs through the year, restarts each January.
 */
class DocumentNumber
{
    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function roman(int $month): string
    {
        return self::ROMAN[$month] ?? throw new InvalidArgumentException("Invalid month $month");
    }

    public function next(string $type, ?CarbonInterface $date = null): string
    {
        $type = strtoupper($type);
        if (! in_array($type, config('avos.document_types'), true)) {
            throw new InvalidArgumentException("Unknown document type $type");
        }
        $date ??= now();
        $no = $this->increment($type, (int) $date->year, (int) $date->month);
        $padding = (int) Setting::get('doc_number_padding', 2);
        $suffix = config('avos.company.doc_suffix');

        return sprintf('%s/%s-%s/%s/%d', str_pad((string) $no, $padding, '0', STR_PAD_LEFT), $type, $suffix, self::roman((int) $date->month), $date->year);
    }

    public function nextProjectCode(?CarbonInterface $startDate = null): string
    {
        $date = $startDate ?? now();
        $no = $this->increment('PRJ', (int) $date->year, 0);

        return sprintf('PRJ-%s%s-%03d', $date->format('y'), $date->format('m'), $no);
    }

    private function increment(string $type, int $year, int $month): int
    {
        return DB::transaction(function () use ($type, $year, $month) {
            $seq = DocumentSequence::where(['doc_type' => $type, 'year' => $year, 'month' => $month])
                ->lockForUpdate()->first();
            if (! $seq) {
                $start = (int) Setting::get('doc_number_start', 1);
                $seq = DocumentSequence::create(['doc_type' => $type, 'year' => $year, 'month' => $month, 'last_number' => $start - 1]);
                $seq = DocumentSequence::whereKey($seq->id)->lockForUpdate()->first();
            }
            $seq->increment('last_number');

            return $seq->last_number;
        });
    }
}
