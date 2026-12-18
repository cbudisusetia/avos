<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Builds the Coretax "Faktur Keluaran" XML for bulk import (TaxInvoiceBulk).
 * Layout follows DJP's published XML template; check it against the latest
 * template on pajak.go.id before the first real upload.
 */
class CoretaxExport
{
    /** Coretax unit-of-measure codes (UM.xxxx). Anything unknown goes to the default. */
    private const UNITS = ['unit' => 'UM.0018', 'pcs' => 'UM.0021', 'set' => 'UM.0019', 'lot' => 'UM.0033', 'lisensi' => 'UM.0033', 'license' => 'UM.0033'];

    public function problems(Invoice $inv): array
    {
        $p = [];
        $b = $inv->bill_to ?? [];
        if (empty($b['npwp']) && empty($b['nik'])) {
            $p[] = __('Customer has no NPWP or NIK');
        }
        if (! Setting::get('company_npwp')) {
            $p[] = __('Avitek NPWP not set in Settings');
        }

        return $p;
    }

    public function xml(Collection $invoices): string
    {
        $npwp = self::digits(Setting::get('company_npwp'));
        $x = new \XMLWriter;
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'utf-8');
        $x->startElement('TaxInvoiceBulk');
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $x->writeAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $x->writeElement('TIN', $npwp);
        $x->startElement('ListOfTaxInvoice');
        foreach ($invoices as $inv) {
            $this->invoice($x, $inv, $npwp);
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }

    private function invoice(\XMLWriter $x, Invoice $inv, string $npwp): void
    {
        $b = $inv->bill_to ?? [];
        $buyerTin = self::digits($b['npwp'] ?? '');
        $hasTin = $buyerTin !== '';
        $x->startElement('TaxInvoice');
        $x->writeElement('TaxInvoiceDate', $inv->date->toDateString());
        $x->writeElement('TaxInvoiceOpt', 'Normal');
        $x->writeElement('TrxCode', $inv->faktur_code ?: '04');
        $x->writeElement('AddInfo', '');
        $x->writeElement('CustomDoc', '');
        $x->writeElement('RefDesc', $inv->number);
        $x->writeElement('FacilityStamp', '');
        $x->writeElement('SellerIDTKU', $npwp.'000000');
        $x->writeElement('BuyerTin', $hasTin ? $buyerTin : '0000000000000000');
        $x->writeElement('BuyerDocument', $hasTin ? 'TIN' : 'National ID');
        $x->writeElement('BuyerCountry', 'IDN');
        $x->writeElement('BuyerDocumentNumber', $hasTin ? '-' : self::digits($b['nik'] ?? ''));
        $x->writeElement('BuyerName', $b['name'] ?? $inv->customer->name);
        $x->writeElement('BuyerAdress', trim(preg_replace('/\s+/', ' ', (string) ($b['tax_address'] ?? ''))));
        $x->writeElement('BuyerEmail', $b['email'] ?? '');
        $x->writeElement('BuyerIDTKU', ! empty($b['id_tku']) ? self::digits($b['id_tku']) : ($hasTin ? $buyerTin.'000000' : '000000'));
        $x->startElement('ListOfGoodService');

        // Spread invoice-level discount and DP deduction over the lines so the DPP matches the invoice.
        $gross = (float) $inv->subtotal_product + (float) $inv->subtotal_service;
        $less = (float) $inv->discount_amount + (float) $inv->dp_deduction;
        $rate = (float) $inv->ppn_rate;
        $lines = $inv->lines->values();
        $sumBase = 0;
        foreach ($lines as $i => $l) {
            $share = $gross > 0 ? round($less * (float) $l->line_total / $gross, 2) : 0;
            $base = $i === $lines->count() - 1 ? round((float) $inv->dpp - $sumBase, 2) : round((float) $l->line_total - $share, 2);
            $sumBase += $base;
            $other = round($base * 11 / 12, 2);
            $x->startElement('GoodService');
            $x->writeElement('Opt', $l->item_group === 'service' ? 'B' : 'A');
            $x->writeElement('Code', $l->coretax_code ?: '000000');
            $x->writeElement('Name', trim(($l->part_no ? $l->part_no.' ' : '').$l->description));
            $x->writeElement('Unit', self::UNITS[strtolower((string) $l->uom)] ?? 'UM.0018');
            $x->writeElement('Price', self::num($l->unit_price));
            $x->writeElement('Qty', self::num($l->qty));
            $x->writeElement('TotalDiscount', self::num((float) $l->qty * (float) $l->unit_price - $base));
            $x->writeElement('TaxBase', self::num($base));
            $x->writeElement('OtherTaxBase', self::num($other));
            $x->writeElement('VATRate', '12');
            $x->writeElement('VAT', self::num(round($other * 0.12, 2)));
            $x->writeElement('STLGRate', '0');
            $x->writeElement('STLG', '0');
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
    }

    private static function digits(?string $s): string
    {
        return preg_replace('/\D+/', '', (string) $s);
    }

    private static function num($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
