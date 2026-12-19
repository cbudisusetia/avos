<?php

namespace App\Services\Import;

use Smalot\PdfParser\Parser;

/**
 * Reads a Faktur Pajak PDF downloaded from Coretax: buyer identity as DJP holds it (name, address,
 * NPWP, NITKU), faktur number and date, the invoice reference, DPP and PPN.
 */
class FakturPdfParser
{
    private const MONTHS = ['januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7,
        'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12];

    public function parse(string $path, string $fileName): array
    {
        $text = (new Parser)->parseFile($path)->getText();

        return $this->parseText($text, $fileName);
    }

    public function parseText(string $text, string $fileName): array
    {
        $t = str_replace(["\r", "\t"], ["\n", ' '], $text);
        $d = ['file' => $fileName, 'warnings' => []];
        if (! preg_match('/Faktur\s+Pajak/i', $t) || ! preg_match('/Kode dan Nomor Seri Faktur Pajak\s*:\s*(\d{17})/i', $t, $m)) {
            return $d + ['error' => 'Not a Coretax Faktur Pajak PDF.', 'warnings' => ['Not a Coretax Faktur Pajak PDF.']];
        }
        $d['faktur_no'] = $m[1];
        $d['faktur_code'] = substr($m[1], 0, 2);
        // Digits 3-4: 00 = normal, 01, 02 ... = replacement (pengganti); the highest one is the valid faktur.
        $d['revision'] = (int) substr($m[1], 2, 2);
        $d['replacement'] = $d['revision'] > 0;
        $d['series'] = substr($m[1], 0, 2).substr($m[1], 4); // same for a faktur and its replacements

        // Buyer block: between "Pembeli ..." and "NIK"/"Email".
        $buyer = preg_split('/Pembeli Barang Kena Pajak[^\n]*\n/i', $t)[1] ?? '';
        if (preg_match('/Nama\s*:\s*(.+)/', $buyer, $m)) {
            $d['buyer_name'] = trim($m[1]);
        }
        if (preg_match('/Alamat\s*:\s*(.+?)\s*(?:#(\d{22}))?\s*\n\s*NPWP\s*:/s', $buyer, $m)) {
            $d['buyer_address'] = trim(preg_replace('/\s+/', ' ', preg_replace('/\s*,\s*/', ', ', $m[1])), ' ,');
            $d['buyer_nitku'] = $m[2] ?? null;
        }
        if (preg_match('/NPWP\s*:\s*(\d{15,16})/', $buyer, $m)) {
            $d['buyer_npwp'] = $m[1];
        }
        if (preg_match('/NIK\s*:\s*(\d{16})/', $buyer, $m)) {
            $d['buyer_nik'] = $m[1];
        }
        if (preg_match('/Email\s*:\s*(\S+@\S+)/', $buyer, $m)) {
            $d['buyer_email'] = $m[1];
        }
        $d['buyer_nitku'] ??= isset($d['buyer_npwp']) && preg_match('/#(\d{22})/', $buyer, $m) ? $m[1] : null;

        $d['dpp'] = $this->amount($t, 'Dasar Pengenaan Pajak');
        $d['ppn'] = $this->amount($t, 'Jumlah PPN(?:\s*\([^)]*\))?');
        $d['gross'] = $this->amount($t, 'Harga Jual \/ Penggantian \/ Uang Muka \/ Termin');
        $d['is_down_payment'] = (bool) preg_match('/Uang muka sebesar/i', $t);
        if (preg_match('/,\s*(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', $t, $m) && isset(self::MONTHS[strtolower($m[2])])) {
            $d['date'] = sprintf('%04d-%02d-%02d', $m[3], self::MONTHS[strtolower($m[2])], $m[1]);
        }
        if (preg_match('/Referensi\s*:\s*([^)\n]+)/i', $t, $m)) {
            $d['reference'] = trim($m[1]);
        }
        if (! empty($d['reference']) && ($inv = self::invoiceNumber($d['reference'], $d['date'] ?? null))) {
            $d['invoice_number'] = $inv;
        }
        foreach (['buyer_name' => 'Buyer name not found.', 'buyer_npwp' => 'Buyer NPWP not found.', 'date' => 'Faktur date not found.'] as $k => $w) {
            if (empty($d[$k])) {
                $d['warnings'][] = $w;
            }
        }

        return $d;
    }

    private function amount(string $t, string $label): ?float
    {
        if (! preg_match('/'.$label.'\s+([\d.]+,\d{2})/i', $t, $m)) {
            return null;
        }

        return (float) str_replace(['.', ','], ['', '.'], $m[1]);
    }

    /**
     * AVOS invoice number from a faktur "Referensi", tolerating typing slips seen in Coretax:
     * "23/AVT/VIII/2026" (no INV), "07/INV-AVT/VI2026" (no slash), "07/INV-AVT/X" (no year: faktur year).
     */
    public static function invoiceNumber(string $ref, ?string $fakturDate = null): ?string
    {
        if (preg_match('#(\d{1,3})\s*/\s*(?:(INV|PI)-)?AVT\s*/\s*([IVXLC]+)\s*/?\s*(\d{4})?(?![\dIVXLC])#i', $ref, $n)) {
            $year = ! empty($n[4]) ? $n[4] : ($fakturDate ? substr($fakturDate, 0, 4) : null);

            return $year ? sprintf('%02d/%s-AVT/%s/%s', $n[1], strtoupper($n[2] ?: 'INV'), strtoupper($n[3]), $year) : null;
        }

        return null;
    }
}
