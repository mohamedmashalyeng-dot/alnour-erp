<?php

namespace Tests\Feature\Accounting;

use App\Livewire\Dashboard;
use App\Modules\Accounting\Models\Account;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Treasury\Livewire\CashIndex;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Services\TreasuryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DrawerAndSafeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function cashSale(int $price): void
    {
        $product = Product::factory()->create(['selling_price' => $price]);
        $this->stock($this->branch, $product, 5);
        app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => $price]]]);
    }

    private function treasury(): TreasuryService
    {
        return app(TreasuryService::class);
    }

    public function test_drawer_carries_over_to_the_next_day_until_it_is_collected_into_the_branch_safe(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(10000);

        $day1 = $this->treasury()->drawerPosition($this->branch->id);
        $this->assertSame(0, $day1['opening']);
        $this->assertSame(10000, $day1['received']);
        $this->assertSame(10000, $day1['available']);
        $this->assertSame(0, $day1['safe_balance']);

        // Nothing was collected: the next day starts with the money that is still in the drawer.
        Carbon::setTestNow(now()->addDay());
        $day2 = $this->treasury()->drawerPosition($this->branch->id);
        $this->assertSame(10000, $day2['opening']);
        $this->assertSame(0, $day2['received']);
        $this->assertSame(10000, $day2['available']);

        // Collection moves the whole drawer into the branch safe (the main safe is the sum of the branch safes).
        $movement = $this->treasury()->collect($this->branch->id);
        $this->assertSame('collection', $movement->type);
        $day2 = $this->treasury()->drawerPosition($this->branch->id);
        $this->assertSame(0, $day2['available']);
        $this->assertSame(10000, $day2['collected']);
        $this->assertSame(10000, $day2['safe_balance']);

        Carbon::setTestNow(now()->addDay());
        $this->assertSame(0, $this->treasury()->drawerPosition($this->branch->id)['opening']);

        // An empty drawer cannot be collected.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->treasury()->collect($this->branch->id);
    }

    public function test_withdrawal_leaves_the_safe_as_owner_drawings(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(20000);
        $this->treasury()->collect($this->branch->id);
        $safe = $this->treasury()->branchSafe($this->branch->id);

        $this->treasury()->withdraw($safe, 5000, null, 'owner');

        $this->assertSame(15000, $this->treasury()->balance($safe->account_id));
        $this->assertSame(5000, $this->treasury()->balance(Account::where('code', '3300')->value('id')));
        $this->assertSame(1, CashRegister::where('branch_id', $this->branch->id)->where('kind', 'safe')->count());
    }

    public function test_cashier_cannot_collect_or_withdraw(): void
    {
        $this->actingAsRole('cashier', [$this->branch]);
        $this->expectException(AuthorizationException::class);
        $this->treasury()->collect($this->branch->id, 100);
    }

    public function test_dashboard_adds_an_expense_from_the_drawer_and_shows_the_available_cash(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(10000);
        $category = ExpenseCategory::where('code', 'STORE')->firstOrFail();

        Livewire::test(Dashboard::class)
            ->assertSee(money(10000))
            ->set('expense.expense_category_id', (string) $category->id)->set('expense.description', 'Tea and cleaning')->set('expense.amount', '25.50')
            ->call('saveExpense')->assertHasNoErrors()
            ->assertSet('expense.amount', '')
            ->assertSee(money(10000 - 2550));

        $expense = Expense::sole();
        $this->assertSame('approved', $expense->status);                       // posted at once, no approval step
        $this->assertSame(2550, $expense->total);
        $this->assertSame($this->treasury()->defaultRegister($this->branch->id)->id, $expense->cash_register_id);
        $position = $this->treasury()->drawerPosition($this->branch->id);
        $this->assertSame(2550, $position['expenses']);
        $this->assertSame(7450, $position['available']);
    }

    public function test_dashboard_expense_needs_a_category_and_a_valid_amount(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);

        Livewire::test(Dashboard::class)->call('saveExpense')->assertHasErrors(['expense.expense_category_id', 'expense.description', 'expense.amount'])
            ->set('expense.expense_category_id', (string) ExpenseCategory::first()->id)->set('expense.description', 'x')->set('expense.amount', 'abc')
            ->call('saveExpense')->assertHasErrors('expense.amount');
        $this->assertSame(0, Expense::count());
    }

    public function test_dashboard_collects_the_drawer_for_a_manager_but_not_for_a_cashier(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(10000);

        Livewire::test(Dashboard::class)->call('collectDrawer', $this->branch->id)->assertHasNoErrors();
        $this->assertSame(10000, $this->treasury()->drawerPosition($this->branch->id)['safe_balance']);

        $this->actingAsRole('cashier', [$this->branch]);
        Livewire::test(Dashboard::class)->call('collectDrawer', $this->branch->id)->assertForbidden();
    }

    public function test_cash_page_collect_and_withdraw_shortcuts_prefill_the_movement_form(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(10000);

        $test = Livewire::test(CashIndex::class)->assertSee(__('Main safe'))
            ->call('startMovement', 'collection', $this->branch->id)
            ->assertSet('showMovement', true)->assertSet('movement.type', 'collection')->assertSet('movement.amount', '100.00');
        $test->call('saveMovement')->assertHasNoErrors();
        $this->assertSame(10000, $this->treasury()->drawerPosition($this->branch->id)['safe_balance']);

        // the drawer is empty after the collection: a withdrawal from it is refused
        Livewire::test(CashIndex::class)->call('startMovement', 'withdrawal', $this->branch->id)
            ->set('movement.amount', '40')->call('saveMovement')->assertHasErrors('amount');

        $this->cashSale(5000);
        Livewire::test(CashIndex::class)->call('startMovement', 'withdrawal', $this->branch->id)
            ->assertSet('movement.type', 'withdrawal')->set('movement.amount', '40')
            ->call('saveMovement')->assertHasNoErrors();
        $position = $this->treasury()->drawerPosition($this->branch->id);
        $this->assertSame(1000, $position['available']);
        $this->assertSame(4000, $position['withdrawn']);
        $this->assertSame(4000, $this->treasury()->balance(Account::where('code', '3300')->value('id')));
    }

    public function test_expense_can_be_voided_and_cash_returns_to_the_drawer(): void
    {
        $this->actingAsRole('branch-manager', [$this->branch]);
        $this->cashSale(10000);
        $this->actingAsRole('accountant', [$this->branch]);
        $svc = app(\App\Modules\Expenses\Services\ExpenseService::class);
        $expense = $svc->save(['branch_id' => $this->branch->id, 'expense_category_id' => ExpenseCategory::where('code', 'STORE')->value('id'),
            'expense_date' => today()->toDateString(), 'description' => 'Water', 'amount' => 3000, 'payment_source' => 'cash',
            'cash_register_id' => $this->treasury()->defaultRegister($this->branch->id)->id]);
        $this->assertSame(7000, $this->treasury()->drawerPosition($this->branch->id)['available']);

        $svc->void($expense, 'entered by mistake');

        $this->assertSame('voided', $expense->fresh()->status);
        $this->assertSame(10000, $this->treasury()->drawerPosition($this->branch->id)['available']);
        $this->assertSame(0, $this->treasury()->drawerPosition($this->branch->id)['expenses']);
    }
}
