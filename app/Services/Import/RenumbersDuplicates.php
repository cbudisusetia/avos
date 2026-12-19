<?php

namespace App\Services\Import;

use App\Models\ImportRow;
use Illuminate\Validation\ValidationException;

/**
 * A document number used twice by mistake in the old files (already taken in AVOS):
 * the person keeps the file under the next free suffix (-B, -C, ...) so both stay recorded.
 */
trait RenumbersDuplicates
{
    abstract protected function numberTaken(string $number): bool;

    public function renumber(ImportRow $row): string
    {
        if ($row->status !== 'pending' || ! $row->number || ! $this->numberTaken($row->number)) {
            throw ValidationException::withMessages(['row' => __('This number is free; no suffix needed.')]);
        }
        $base = preg_replace('/-[B-Z]$/', '', $row->number);
        foreach (range('B', 'Z') as $letter) {
            $candidate = $base.'-'.$letter;
            $inBatch = ImportRow::where('import_batch_id', $row->import_batch_id)->where('number', $candidate)->whereKeyNot($row->id)->whereIn('status', ['pending', 'imported'])->exists();
            if (! $this->numberTaken($candidate) && ! $inBatch) {
                $warnings = array_values(array_filter($row->warnings ?? [], fn ($w) => ! str_starts_with($w, 'Another file has the same')));
                $row->update(['number' => $candidate, 'warnings' => $warnings,
                    'data' => array_merge($row->data ?? [], ['original_number' => $row->number, 'number' => $candidate])]);

                return $candidate;
            }
        }
        throw ValidationException::withMessages(['row' => __('No free suffix left for this number.')]);
    }
}
