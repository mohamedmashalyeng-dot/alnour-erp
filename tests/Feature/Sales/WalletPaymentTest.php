<?php

namespace Tests\Feature\Sales;

use App\Modules\Accounting\Services\AccountResolver;
use App\Modules\Accounting\Services\FinancialReports;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Livewire\Pos;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** InstaPay and Vodafone Cash: taken at the POS and on invoices, booked to their own wallet accounts. */
class WalletPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
        $this->product = Product::factory()->create(['selling_price' => 100000]);
        $this->stock($this->branch, $this->product, 10);
    }

    private function balanceOf(string $key): int
    {
        return app(FinancialReports::class)->sumAccounts([app(AccountResolver::class)->id($key)], [$this->branch->id], null, null);
    }

    public function test_a_sale_can_be_split_between_cash_instapay_and_vodafone_cash(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);

        $sale = app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [
                ['method' => 'cash', 'amount' => 20000],
                ['method' => 'instapay', 'amount' => 50000, 'reference' => 'IPN-778899'],
                ['method' => 'vodafone_cash', 'amount' => 30000, 'reference' => '01001234567'],
            ]]);

        $this->assertSame(0, $sale->balanceDue());
        $this->assertSame(['cash', 'instapay', 'vodafone_cash'], Payment::orderBy('id')->get()->map(fn ($p) => $p->method->value)->all());
        $this->assertSame('IPN-778899', Payment::where('method', 'instapay')->value('reference'));

        // Each wallet has its own account; nothing lands in the drawer or the bank by mistake.
        $this->assertSame(50000, $this->balanceOf('instapay.wallet'));
        $this->assertSame(30000, $this->balanceOf('vodafone_cash.wallet'));
        $this->assertSame(0, $this->balanceOf('ar'));
        $this->assertNull(Payment::where('method', 'instapay')->value('cash_register_id'));

        $dashboard = app(FinancialReports::class)->dashboard([$this->branch->id], today()->toDateString(), today()->toDateString());
        $this->assertSame(80000, $dashboard['wallets']);
    }

    public function test_pos_offers_the_wallet_buttons_and_completes_with_them(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);

        Livewire::test(Pos::class)
            ->assertSee(__('InstaPay'))->assertSee(__('Vodafone Cash'))
            ->call('addProduct', $this->product->id)
            ->call('addPayment', 'vodafone_cash')
            ->set('payments.0.reference', '01009998887')
            ->call('complete')->assertHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame(PaymentMethod::VodafoneCash, $payment->method);
        $this->assertSame('01009998887', $payment->reference);
        $this->assertSame(100000, $this->balanceOf('vodafone_cash.wallet'));
    }

    public function test_the_rest_of_an_invoice_can_be_paid_by_instapay(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('cashier', [$this->branch]);
        $sale = app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 40000]]]);

        Livewire::test(SaleShow::class, ['sale' => $sale])
            ->call('openPayment')->set('payment.method', 'instapay')->call('recordPayment')->assertHasNoErrors();

        $this->assertSame(0, $sale->refresh()->balanceDue());
        $this->assertSame(60000, $this->balanceOf('instapay.wallet'));
        $this->assertSame(0, $this->balanceOf('ar'));
    }

    public function test_an_expense_can_be_paid_from_a_wallet(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $svc = app(ExpenseService::class);
        $expense = $svc->submit($svc->save(['branch_id' => $this->branch->id, 'expense_category_id' => ExpenseCategory::where('code', 'POWER')->value('id'),
            'expense_date' => today()->toDateString(), 'description' => 'Electricity bill', 'amount' => 25000, 'payment_source' => 'vodafone_cash']));
        $this->actingAsSuperAdmin();
        $svc->approve($expense);

        $this->assertSame(-25000, $this->balanceOf('vodafone_cash.wallet'));
        $this->assertSame(__('Vodafone Cash'), $expense->refresh()->sourceLabel());
    }

    public function test_store_credit_still_cannot_be_chosen_in_a_payment_form(): void
    {
        $this->assertNotContains(PaymentMethod::StoreCredit, PaymentMethod::tender());
        $this->assertNotContains(PaymentMethod::StoreCredit, Pos::methods());
        $this->assertContains(PaymentMethod::InstaPay, PaymentMethod::refundable());
    }
}
