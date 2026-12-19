<?php

namespace App\Services\Import\Concerns;

use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Support\Str;

/** Customer lookup by name ("PT. Abc Tbk" = "Abc"), or a new customer flagged for checking. */
trait MatchesCustomers
{
    protected function findCustomer(string $name): ?Customer
    {
        $key = $this->key($name);

        return $key === '' ? null : Customer::all()->first(fn ($c) => $this->key($c->name) === $key || $this->key((string) $c->code) === $key);
    }

    protected function findOrCreateCustomer(string $name, array $attrs = [], string $source = 'import'): Customer
    {
        $name = trim($name) ?: __('Unknown customer');
        if ($c = $this->findCustomer($name)) {
            return $c;
        }
        $c = Customer::create($attrs + [
            'code' => $this->code($name), 'name' => Str::limit($name, 250, ''),
            'type' => preg_match('/BPJS|kementerian|dinas|pemerintah|\bBUMN\b|persero/i', $name) ? 'government' : 'end_user',
            'notes' => __('Created by Excel import, please check.'),
        ]);
        AuditLog::record('customer_auto_created', $c, null, ['name' => $name], 'From '.$source);

        return $c;
    }

    protected function key(string $name): string
    {
        $n = Str::lower($name);
        $n = preg_replace('/^(pt|cv)\.?\s+/', '', $n);

        return preg_replace('/[^a-z0-9]/', '', preg_replace('/\b(tbk|persero)\b/', '', $n));
    }

    protected function code(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/^(PT|CV)\.?\s+/i', '', preg_replace('/[^A-Za-z ]/', ' ', $name))));
        $base = Str::upper(count($words) > 1 ? implode('', array_map(fn ($w) => $w[0] ?? '', array_slice($words, 0, 4))) : Str::substr($words[0] ?? 'CUS', 0, 4)) ?: 'CUS';
        $code = $base;
        for ($i = 2; Customer::where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }
}
