<?php

namespace Tests\Unit;

use App\Services\DocumentNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DocumentNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_format_and_monthly_restart(): void
    {
        $n = app(DocumentNumber::class);
        $dec = Carbon::create(2026, 12, 18);
        $this->assertSame('01/PO-AVT/XII/2026', $n->next('PO', $dec));
        $this->assertSame('02/PO-AVT/XII/2026', $n->next('PO', $dec));
        $this->assertSame('01/DO-AVT/XII/2026', $n->next('DO', $dec)); // per type
        $this->assertSame('01/PO-AVT/I/2027', $n->next('PO', Carbon::create(2027, 1, 2))); // restarts monthly
        $this->assertSame('01/INV-AVT/IV/2026', $n->next('INV', Carbon::create(2026, 4, 1)));
    }

    public function test_three_digit_numbers_after_99(): void
    {
        $n = app(DocumentNumber::class);
        $d = Carbon::create(2026, 12, 1);
        for ($i = 1; $i < 100; $i++) {
            $n->next('INV', $d);
        }
        $this->assertSame('100/INV-AVT/XII/2026', $n->next('INV', $d));
    }

    public function test_project_code_runs_through_year(): void
    {
        $n = app(DocumentNumber::class);
        $this->assertSame('PRJ-2612-001', $n->nextProjectCode(Carbon::create(2026, 12, 5)));
        $this->assertSame('PRJ-2611-002', $n->nextProjectCode(Carbon::create(2026, 11, 5))); // month is indicative, number continues
        $this->assertSame('PRJ-2701-001', $n->nextProjectCode(Carbon::create(2027, 1, 3))); // restarts each January
    }

    public function test_roman_months(): void
    {
        $this->assertSame('IX', DocumentNumber::roman(9));
        $this->assertSame('XII', DocumentNumber::roman(12));
    }
}
