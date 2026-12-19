<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_notes_can_be_edited_with_the_module_permission_only(): void
    {
        $this->seedBase();
        $c = Customer::create(['code' => 'ACM', 'name' => 'PT Acme']);
        $ops = $this->userWithRoles(['operations']);
        $wh = $this->userWithRoles(['warehouse']);

        $this->actingAs($ops)->get(route('customers.show', $c))->assertOk()->assertSee(__('Save notes'));
        $this->actingAs($ops)->patch(route('notes.update', ['customer', $c->id]), ['notes' => 'Kirim tagihan ke finance lt. 3'])->assertRedirect();
        $this->assertSame('Kirim tagihan ke finance lt. 3', $c->fresh()->notes);

        $p = Product::create(['part_no' => 'X1', 'name' => 'Cam', 'uom' => 'unit']);
        $this->actingAs($wh)->patch(route('notes.update', ['product', $p->id]), ['notes' => 'x'])->assertForbidden();
        $this->actingAs($ops)->patch(route('notes.update', ['nothing', 1]), ['notes' => 'x'])->assertNotFound();
    }
}
