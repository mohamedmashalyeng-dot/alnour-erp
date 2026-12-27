<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Sales\Livewire\Pos;
use App\Modules\Sales\Livewire\QuickSale;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\ReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PosAndPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_completes_a_sale_from_the_pos_screen(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 25000, 'barcode' => '2900000000017']);
        $this->stock($branch, $product, 3);
        $this->actingAsRole('cashier', [$branch]);

        Livewire::test(Pos::class)
            ->set('scan', '2900000000017')->call('scanCode')
            ->set('scan', '2900000000017')->call('scanCode')
            ->assertSet('cart.'.$product->id.'.qty', 2)
            ->call('addPayment', 'cash')
            ->assertSet('payments.0.amount', '500.00')
            ->set('payments.0.tendered', '600')
            ->assertSee(money(10000))
            ->call('complete')
            ->assertHasNoErrors()
            ->assertSet('cart', []);

        $sale = Sale::sole();
        $this->assertSame(50000, $sale->total);
        $this->assertSame(1, $this->qty($branch, $product));
    }

    public function test_quick_sale_page_scans_several_items_and_completes_one_invoice(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 25000, 'barcode' => '2900000000017']);
        $this->stock($branch, $product, 3);
        $this->actingAsRole('cashier', [$branch]);

        $this->get(route('pos.quick'))->assertOk();

        Livewire::test(QuickSale::class)
            ->set('scan', 'unknown-code')->call('scanCode')
            ->assertDispatched('pos-beep', ok: false)->assertHasErrors('scan')
            ->set('scan', '2900000000017')->call('scanCode')
            ->assertDispatched('pos-beep', ok: true)
            ->set('scan', '2900000000017')->call('scanCode')
            ->assertSet('cart.'.$product->id.'.qty', 2)
            ->call('complete')
            ->assertHasErrors(['name', 'phone'])
            ->set('name', 'Ahmed Ali')->set('phone', '01012345678')->set('method', 'cash')
            ->call('complete')
            ->assertHasNoErrors()
            ->assertSet('cart', []);

        $sale = Sale::sole();
        $this->assertSame(50000, $sale->total);
        $this->assertSame(50000, $sale->paid_amount);
        $this->assertSame('Ahmed Ali', $sale->customer->name);
        $this->assertSame(1, $this->qty($branch, $product));
    }

    public function test_quick_sale_links_a_prescription_and_delivers_later(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 25000, 'barcode' => '2900000000017']);
        $this->stock($branch, $product, 3);
        $customer = Customer::factory()->create(['name' => 'Mona', 'phone' => '01099999999']);
        $this->actingAsRole('super-admin', [$branch]);
        $rx = app(\App\Modules\Optical\Services\PrescriptionService::class)->create($customer, [
            'branch_id' => $branch->id, 'type' => 'spectacles', 'examined_on' => today()->toDateString(), 'expires_on' => today()->addYear()->toDateString(),
            'od_sph' => '-2.25', 'od_cyl' => '-0.75', 'od_axis' => '180', 'od_add' => '', 'os_sph' => '-2.00', 'os_cyl' => '', 'os_axis' => '', 'os_add' => '',
            'pd' => '63.5', 'medical_notes' => '',
        ]);
        $due = today()->addDays(5)->toDateString();

        Livewire::test(QuickSale::class)
            ->set('scan', '2900000000017')->call('scanCode')
            ->set('phone', '01099999999')
            ->assertSet('name', 'Mona')
            ->assertSee($rx->number)
            ->set('prescriptionId', $rx->id)
            ->assertSet('deliverLater', true)
            ->set('deliveryDueOn', $due)
            ->call('complete')
            ->assertHasNoErrors()
            ->assertSet('cart', []);

        $sale = Sale::sole();
        $this->assertSame($rx->id, $sale->prescription_id);
        $this->assertSame(\App\Modules\Sales\Enums\DeliveryStatus::Pending, $sale->delivery_status);
        $this->assertSame($due, $sale->delivery_due_on->toDateString());
    }

    public function test_pos_search_lists_products_never_stocked_in_the_branch(): void
    {
        $branch = Branch::factory()->create();
        $stocked = Product::factory()->create(['name' => 'Frame stocked']);
        $neverStocked = Product::factory()->create(['name' => 'Frame never stocked']);
        $this->stock($branch, $stocked, 2);
        $this->actingAsRole('cashier', [$branch]);

        // A product with no inventory row in this branch used to crash the screen (undefined array key).
        Livewire::test(Pos::class)
            ->set('search', 'Frame')
            ->assertOk()
            ->assertSee('Frame never stocked')
            ->assertSee(__('Stock').': 0');
        $this->assertNotNull($neverStocked->id);
    }

    public function test_pos_rejects_unknown_codes_and_holds_drafts(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create();
        $this->stock($branch, $product, 3);
        $this->actingAsRole('cashier', [$branch]);

        Livewire::test(Pos::class)
            ->set('scan', 'NOPE')->call('scanCode')->assertHasErrors('scan')
            ->call('addProduct', $product->id)
            ->call('hold');

        $draft = Sale::sole();
        $this->assertSame('draft', $draft->status->value);
        $this->assertSame(3, $this->qty($branch, $product), 'Drafts do not move stock');
        $this->assertNull($draft->invoice_number);
    }

    public function test_all_phase_two_pages_and_documents_render(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create();
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();
        $this->stock($branch, $product, 10);
        $this->actingAsRole('admin', [$branch]);

        $sale = app(SaleService::class)->complete([
            'uuid' => (string) Str::uuid(), 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ]);
        $return = app(ReturnService::class)->create($sale, [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'condition' => 'good', 'disposition' => 'restock']], 'Test');
        $po = app(PurchaseService::class)->saveDraft([
            'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'order_date' => today()->toDateString(),
            'lines' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1000]],
        ]);
        $po = app(PurchaseService::class)->confirm($po);
        app(PaymentService::class)->paySupplier($supplier, $branch, PaymentMethod::Cash, [$po->id => 500]);

        $pages = [
            route('dashboard'), route('pos'), route('sales.dashboard'), route('sales.index'), route('sales.show', $sale),
            route('returns.index'), route('returns.create', ['invoice' => $sale->invoice_number]), route('returns.show', $return),
            route('customers.index'), route('customers.show', $customer), route('customers.show', [$customer, 'tab' => 'statement']),
            route('suppliers.index'), route('suppliers.show', $supplier),
            route('purchases.index'), route('purchases.create'), route('purchases.show', $po), route('payments.index'),
            route('sales.receipt', $sale), route('sales.invoice', $sale),
            route('customers.statement', $customer), route('suppliers.statement', $supplier),
            route('settings.index'), route('audit.index'), route('users.index'), route('branches.index'), route('branches.show', $branch),
            route('categories.index'), route('brands.index'), route('inventory.index'), route('inventory.operations'), route('inventory.movements'),
            route('transfers.index'), route('transfers.create'), route('products.index'), route('products.create'),
        ];
        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $pdf = $this->get(route('sales.pdf', $sale));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('purchases.pdf', $po))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // English locale renders LTR.
        $this->get(route('locale', 'en'));
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('dir="ltr"', false);
    }
}
