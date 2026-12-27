<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Livewire\SaleIndex;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceTabsTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoices_page_splits_settled_and_remaining_invoices(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 1000]);
        $this->stock($branch, $product, 10);
        $this->actingAsRole('admin', [$branch]);
        $customer = Customer::factory()->create();

        $sale = fn (int $paid) => app(SaleService::class)->complete([
            'uuid' => (string) Str::uuid(), 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : [],
        ]);
        $settled = $sale(1000);
        $partial = $sale(400);
        $unpaid = $sale(0);

        $this->get(route('sales.index'))->assertOk()->assertSee(__('Settled'));

        $page = Livewire::test(SaleIndex::class);
        $this->assertSame(['all' => 3, 'paid' => 1, 'remaining' => 2, 'cancelled' => 0], $page->viewData('counts'));

        $page->set('tab', 'paid')->assertSee($settled->invoice_number)
            ->assertDontSee($partial->invoice_number)->assertDontSee($unpaid->invoice_number);
        $page->set('tab', 'remaining')->assertDontSee($settled->invoice_number)
            ->assertSee($partial->invoice_number)->assertSee($unpaid->invoice_number);
    }
}
