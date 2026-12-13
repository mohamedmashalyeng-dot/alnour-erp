<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Enums\DeliveryStatus;
use App\Modules\Sales\Livewire\DeliveryIndex;
use App\Modules\Sales\Livewire\Pos;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\DeliveryService;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Glasses made to order: sold with a deposit, handed over later, with the rest collected on delivery. */
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Product $product;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
        $this->product = Product::factory()->create(['selling_price' => 150000]);
        $this->customer = Customer::factory()->create(['name' => 'Mona Adel', 'phone' => '01012345678']);
        $this->stock($this->branch, $this->product, 10);
    }

    private function orderWithDeposit(int $deposit = 50000, ?string $due = null): Sale
    {
        return app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $this->customer->id,
            'deliver_later' => true, 'delivery_due_on' => $due ?? today()->addDays(3)->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => $deposit ? [['method' => 'cash', 'amount' => $deposit]] : []]);
    }

    public function test_counter_sales_are_delivered_at_once_and_old_invoices_are_never_pending(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $sale = app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 150000]]]);

        $this->assertSame(DeliveryStatus::Delivered, $sale->delivery_status);
        $this->assertFalse($sale->awaitingDelivery());
        $this->assertNull($sale->delivered_at, 'Counter sales are handed over at their sale time');
    }

    public function test_an_order_is_made_ready_then_delivered_collecting_the_rest(): void
    {
        $cashier = $this->actingAsRole('cashier', [$this->branch]);
        $sale = $this->orderWithDeposit(50000);
        $this->assertSame(DeliveryStatus::Pending, $sale->delivery_status);
        $this->assertSame(today()->addDays(3)->toDateString(), $sale->delivery_due_on->toDateString());
        $this->assertSame(100000, $sale->balanceDue());

        $deliveries = app(DeliveryService::class);
        $sale = $deliveries->markReady($sale);
        $this->assertSame(DeliveryStatus::Ready, $sale->delivery_status);
        $this->assertNotNull($sale->ready_at);

        $uuid = (string) Str::uuid();
        $sale = $deliveries->deliver($sale, ['uuid' => $uuid, 'method' => 'instapay', 'amount' => 100000, 'reference' => 'IPN-1']);

        $this->assertSame(DeliveryStatus::Delivered, $sale->delivery_status);
        $this->assertSame($cashier->id, $sale->delivered_by);
        $this->assertNotNull($sale->delivered_at);
        $this->assertSame(0, $sale->balanceDue());
        $this->assertSame(2, Payment::count());
        $this->assertSame('instapay', Payment::latest('id')->first()->method->value);

        // Delivering again (double click) is refused and never takes the money twice.
        try {
            $deliveries->deliver($sale, ['uuid' => $uuid, 'method' => 'instapay', 'amount' => 100000]);
            $this->fail('Delivered twice');
        } catch (ValidationException) {
        }
        $this->assertSame(2, Payment::count());
    }

    public function test_delivery_with_an_unpaid_balance_needs_an_explicit_confirmation(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $sale = $this->orderWithDeposit(50000);
        $deliveries = app(DeliveryService::class);

        try {
            $deliveries->deliver($sale, ['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 40000]);
            $this->fail('Delivered with a balance');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('balance', $e->errors());
        }
        // The payment rolled back with the refused delivery.
        $this->assertSame(1, Payment::count());
        $this->assertSame(DeliveryStatus::Pending, $sale->refresh()->delivery_status);

        $sale = $deliveries->deliver($sale, ['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 40000], allowBalance: true);
        $this->assertSame(DeliveryStatus::Delivered, $sale->delivery_status);
        $this->assertSame(60000, $sale->balanceDue());
    }

    public function test_cancelled_orders_cannot_be_delivered_and_leave_the_list(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $sale = $this->orderWithDeposit(50000);
        app(SaleService::class)->cancel($sale, 'Customer changed their mind');

        $this->expectException(ValidationException::class);
        app(DeliveryService::class)->deliver($sale->refresh());
    }

    public function test_only_users_with_the_permission_and_the_branch_can_deliver(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $sale = $this->orderWithDeposit(150000);

        $this->actingAsRole('inventory-clerk', [$this->branch]);
        try {
            app(DeliveryService::class)->deliver($sale);
            $this->fail('Clerk delivered');
        } catch (AuthorizationException) {
        }

        $other = Branch::factory()->create();
        $this->actingAsRole('cashier', [$other]);
        $this->expectException(AuthorizationException::class);
        app(DeliveryService::class)->deliver($sale);
    }

    public function test_pos_sends_deliver_later_and_the_page_lists_and_delivers(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);

        Livewire::test(Pos::class)
            ->call('selectCustomer', $this->customer->id)
            ->call('addProduct', $this->product->id)
            ->call('addPayment', 'cash')->set('payments.0.amount', '500')
            ->set('deliverLater', true)->set('deliveryDueOn', today()->addDay()->toDateString())
            ->call('complete')->assertHasNoErrors();

        $sale = Sale::sole();
        $this->assertSame(DeliveryStatus::Pending, $sale->delivery_status);

        $this->get(route('deliveries.index'))->assertOk()->assertSee($sale->invoice_number)->assertSee('Mona Adel');

        Livewire::test(DeliveryIndex::class)
            ->assertSee($sale->invoice_number)
            ->call('markReady', $sale->id)
            ->call('startDelivery', $sale->id)
            ->assertSet('delivery.amount', '1000.00')
            ->set('delivery.method', 'vodafone_cash')
            ->call('deliver')->assertHasNoErrors()
            ->assertDontSee($sale->invoice_number)
            ->set('tab', 'delivered')->assertSee($sale->invoice_number);

        $sale->refresh();
        $this->assertSame(DeliveryStatus::Delivered, $sale->delivery_status);
        $this->assertSame(0, $sale->balanceDue());
        $this->get(route('sales.show', $sale))->assertOk()->assertSee(__('Delivered'));
    }

    public function test_overdue_orders_are_flagged_and_can_be_rescheduled(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $late = $this->orderWithDeposit(50000, today()->subDays(2)->toDateString());
        $this->orderWithDeposit(50000);
        $this->assertTrue($late->deliveryOverdue());

        Livewire::test(DeliveryIndex::class)
            ->set('tab', 'overdue')->assertSee($late->invoice_number)
            ->assertViewHas('summary', fn ($s) => $s['pending'] === 2 && $s['overdue'] === 1 && $s['to_collect'] === 200000)
            ->call('reschedule', $late->id, today()->addWeek()->toDateString())
            ->assertViewHas('summary', fn ($s) => $s['overdue'] === 0);

        $this->assertFalse($late->refresh()->deliveryOverdue());
        $this->get(route('dashboard'))->assertOk()->assertSee(__(':count invoices waiting for delivery', ['count' => 2]));
    }

    public function test_receipt_shows_the_promised_date(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $sale = $this->orderWithDeposit(50000);

        $this->get(route('sales.receipt', $sale))->assertOk()->assertSee(__('Delivery date'))->assertSee($sale->delivery_due_on->toDateString());
    }
}
