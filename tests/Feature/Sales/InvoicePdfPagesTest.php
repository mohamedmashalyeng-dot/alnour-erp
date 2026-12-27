<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoicePdfPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_small_invoice_prints_on_a_single_pdf_page(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 25000]);
        $this->stock($branch, $product, 3);
        $this->actingAsRole('cashier', [$branch]);
        $customer = Customer::factory()->create();
        $sale = app(SaleService::class)->complete([
            'uuid' => (string) Str::uuid(), 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 25000]],
        ]);

        $content = $this->get(route('sales.pdf', $sale))->assertOk()->getContent();
        $pages = preg_match_all('#/Type\s*/Page(?![a-z])#', $content);
        $this->assertSame(1, $pages);
    }
}
