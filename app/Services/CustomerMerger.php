<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Two customer records for one company (e.g. one created by an import): move every record
 * of the duplicate to the customer that stays, fill its empty tax/contact fields, then
 * remove the duplicate. Tables are found by column name so new modules are covered too.
 */
class CustomerMerger
{
    private const COLUMNS = ['customer_id', 'end_user_id'];

    private const FILL = ['npwp', 'nik', 'id_tku', 'tax_address', 'email', 'phone', 'billing_address', 'sales_user_id'];

    public function merge(Customer $duplicate, Customer $keep): Customer
    {
        if ($duplicate->is($keep)) {
            throw new InvalidArgumentException('Cannot merge a customer into itself.');
        }

        return DB::transaction(function () use ($duplicate, $keep) {
            $moved = [];
            foreach (Schema::getTableListing() as $table) {
                $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
                foreach (self::COLUMNS as $col) {
                    if ($table !== 'customers' && Schema::hasColumn($table, $col)) {
                        $n = DB::table($table)->where($col, $duplicate->id)->update([$col => $keep->id]);
                        if ($n) {
                            $moved[$table.'.'.$col] = $n;
                        }
                    }
                }
            }
            $morph = [$duplicate->getMorphClass()];
            DB::table('attachments')->whereIn('attachable_type', $morph)->where('attachable_id', $duplicate->id)->update(['attachable_id' => $keep->id]);

            $fill = [];
            foreach (self::FILL as $f) {
                if (Schema::hasColumn('customers', $f) && blank($keep->{$f}) && filled($duplicate->{$f})) {
                    $fill[$f] = $duplicate->{$f};
                }
            }
            if ($duplicate->is_wapu && ! $keep->is_wapu) {
                $fill['is_wapu'] = true;
            }
            if (filled($duplicate->notes)) {
                $fill['notes'] = trim(($keep->notes ? $keep->notes."\n" : '').__('Merged from :name', ['name' => $duplicate->name]).': '.$duplicate->notes);
            }
            $keep->update($fill);

            AuditLog::record('customer_merged', $keep, $duplicate->toArray(), ['moved' => $moved, 'filled' => array_keys($fill)], 'Merged customer #'.$duplicate->id.' '.$duplicate->name);
            $duplicate->delete();

            return $keep->fresh();
        });
    }
}
