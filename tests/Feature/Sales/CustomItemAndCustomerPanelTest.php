<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Livewire\Pos;
use App\Modules\Sales\Livewire\QuickSale;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Support\CustomItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CustomItemAndCustomerPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_adds_a_free_line_with_any_description_and_price(): void
    {
        $branch = Branch::factory()->create();
        $frame = Product::factory()->create(['selling_price' => 25000, 'barcode' => '2900000000017']);
        $this->stock($branch, $frame, 3);
        $this->actingAsRole('cashier', [$branch]);

        Livewire::test(Pos::class)
            ->call('addCustomItem')->assertHasErrors(['custom.name', 'custom.price'])
            ->set('custom.name', 'عدسات زيادة')->set('custom.price', '150')->call('addCustomItem')
            ->assertHasNoErrors()->assertSet('showCustom', false)
            ->set('custom.name', 'صيانة')->set('custom.price', '40.50')->call('addCustomItem')
            ->set('scan', '2900000000017')->call('scanCode')
            ->assertSet('cart.c1.name', 'عدسات زيادة')->assertSet('cart.c2.price', 4050)
            ->call('addPayment', 'cash')
            ->call('complete')
            ->assertHasNoErrors()->assertSet('cart', []);

        $sale = Sale::with('items')->sole();
        $this->assertSame(25000 + 15000 + 4050, $sale->total);
        $this->assertEqualsCanonicalizing(['عدسات زيادة', 'صيانة', $frame->name], $sale->items->pluck('product_name')->all());
        $this->assertSame(2, $this->qty($branch, $frame));                // only the real frame moved stock
        $this->assertSame(0, \App\Modules\Inventory\Models\Inventory::where('product_id', CustomItem::product()->id)->count());
    }

    public function test_free_line_is_added_from_quick_sale_too(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('cashier', [$branch]);

        Livewire::test(QuickSale::class)
            ->set('custom.name', 'Lens polish')->set('custom.price', '25')->call('addCustomItem')
            ->set('name', 'Mona')->set('phone', '01099999999')->set('method', 'cash')
            ->call('complete')->assertHasNoErrors();

        $sale = Sale::with('items')->sole();
        $this->assertSame(2500, $sale->total);
        $this->assertSame('Lens polish', $sale->items->sole()->product_name);
    }

    public function test_server_only_accepts_a_price_for_the_hidden_custom_product(): void
    {
        $branch = Branch::factory()->create();
        $frame = Product::factory()->create(['selling_price' => 25000]);
        $this->stock($branch, $frame, 3);
        $this->actingAsRole('cashier', [$branch]);
        $base = ['uuid' => (string) Str::uuid(), 'branch_id' => $branch->id, 'payments' => []];

        // a client-supplied price on a catalogue line is ignored
        $sale = app(SaleService::class)->complete($base + ['customer_id' => Customer::factory()->create()->id, 'items' => [
            ['product_id' => $frame->id, 'quantity' => 1, 'unit_price' => 1],
        ]]);
        $this->assertSame(25000, $sale->total);

        // the hidden product cannot be sold without a description and price
        try {
            app(SaleService::class)->complete(['uuid' => (string) Str::uuid()] + $base + ['customer_id' => Customer::factory()->create()->id,
                'items' => [['product_id' => CustomItem::product()->id, 'quantity' => 1]]]);
            $this->fail('A plain line for the custom product must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // a free line needs a positive price
        $this->expectException(ValidationException::class);
        app(SaleService::class)->complete(['uuid' => (string) Str::uuid()] + $base + ['customer_id' => Customer::factory()->create()->id,
            'items' => [['custom_name' => 'Free', 'unit_price' => 0, 'quantity' => 1]]]);
    }

    public function test_held_sale_keeps_free_lines(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('cashier', [$branch]);

        Livewire::test(Pos::class)
            ->set('custom.name', 'Repair screw')->set('custom.price', '10')->call('addCustomItem')
            ->call('hold')->assertSet('cart', []);

        $draft = Sale::sole();
        Livewire::test(Pos::class)->call('resume', $draft->id)
            ->assertSet('cart.c1.name', 'Repair screw')->assertSet('cart.c1.price', 1000);
    }

    public function test_pos_shows_the_customer_file_and_records_an_exam_inline(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['name' => 'Nadia Hassan', 'phone' => '01055555555', 'address' => 'Nasr City', 'email' => 'nadia@example.test']);
        $this->actingAsRole('cashier', [$branch], ['prescriptions.view', 'prescriptions.manage']);
        $this->assertTrue(auth()->user()->can('prescriptions.manage'));

        $test = Livewire::test(Pos::class)->call('selectCustomer', $customer->id)
            ->assertSee('Nasr City')->assertSee('nadia@example.test');

        $test->call('openExam')->assertSet('showExam', true)
            ->set('exam.od_sph', '-1.25')->set('exam.os_sph', '-1.50')->set('exam.pd', '63')
            ->call('saveExam')->assertHasNoErrors()
            ->assertSet('showExam', false)->assertSet('deliverLater', true);

        $rx = $customer->fresh()->id ? \App\Modules\Optical\Models\Prescription::where('customer_id', $customer->id)->sole() : null;
        $this->assertSame(-125, $rx->od_sph);
        $test->assertSet('prescriptionId', $rx->id)->assertSee($rx->number)->assertSee('-1.25');
    }

    public function test_exam_form_reports_invalid_values_next_to_the_field(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create();
        $this->actingAsRole('cashier', [$branch], ['prescriptions.view', 'prescriptions.manage']);

        Livewire::test(Pos::class)->call('selectCustomer', $customer->id)->call('openExam')
            ->set('exam.od_sph', '-1.30')->call('saveExam')
            ->assertHasErrors(['exam.od_sph', 'exam.os_sph']);
    }

    public function test_cashier_without_prescription_access_never_sees_medical_values(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create();
        $this->actingAsRole('cashier', [$branch]);

        $test = Livewire::test(Pos::class)->call('selectCustomer', $customer->id);
        $this->assertFalse(auth()->user()->can('prescriptions.manage'));
        $test->call('openExam')->assertForbidden();
    }
}
