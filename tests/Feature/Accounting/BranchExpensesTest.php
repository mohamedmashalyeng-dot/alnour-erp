<?php

namespace Tests\Feature\Accounting;

use App\Modules\Branches\Models\Branch;
use App\Modules\Expenses\Livewire\BranchExpenses;
use App\Modules\Expenses\Livewire\ExpenseForm;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Expenses of each branch in detail: rent, electricity, in-store expenses. */
class BranchExpensesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $a;

    private Branch $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Branch::factory()->create(['code' => 'TNT', 'name' => 'طنطا']);
        $this->b = Branch::factory()->create(['code' => 'OSC', 'name' => 'أوسكار']);
    }

    private function expense(Branch $branch, string $category, int $amount, bool $approve = true, string $date = ''): Expense
    {
        $svc = app(ExpenseService::class);
        $e = $svc->save(['branch_id' => $branch->id, 'expense_category_id' => ExpenseCategory::where('code', $category)->value('id'),
            'expense_date' => $date ?: today()->toDateString(), 'description' => $category.' '.$branch->code, 'amount' => $amount, 'payment_source' => 'payable']);
        if (! $approve) {
            // An expense that was still waiting for approval when the approval step was removed (no ledger entry).
            \App\Modules\Accounting\Models\JournalEntry::where(['source_type' => 'expense', 'source_id' => $e->id])->delete();
            \Illuminate\Support\Facades\DB::table('expenses')->where('id', $e->id)->update(['status' => 'submitted']);
            $e->refresh();
        }

        return $e;
    }

    public function test_the_in_store_expenses_category_exists(): void
    {
        $cat = ExpenseCategory::where('code', 'STORE')->first();
        $this->assertNotNull($cat);
        $this->assertSame('مصاريف داخل المحل', $cat->name);
        $this->assertSame('6850', $cat->account->code);
        $this->assertNotNull(ExpenseCategory::where('code', 'RENT')->first());
        $this->assertNotNull(ExpenseCategory::where('code', 'POWER')->first());
    }

    public function test_report_breaks_expenses_down_by_branch_and_category(): void
    {
        $this->actingAsSuperAdmin();
        $this->expense($this->a, 'RENT', 500000);
        $this->expense($this->a, 'POWER', 80000);
        $this->expense($this->a, 'STORE', 15000);
        $this->expense($this->a, 'STORE', 5000);
        $this->expense($this->b, 'RENT', 300000);
        $this->expense($this->b, 'POWER', 60000);
        $this->expense($this->b, 'STORE', 99999, approve: false); // awaiting approval
        $this->expense($this->b, 'RENT', 111111, date: today()->subYear()->toDateString()); // outside the period

        $rent = ExpenseCategory::where('code', 'RENT')->value('id');
        $store = ExpenseCategory::where('code', 'STORE')->value('id');

        Livewire::test(BranchExpenses::class)
            ->set('branch', 0)
            ->assertViewHas('grand', 960000)
            ->assertViewHas('branchTotals', fn ($t) => $t[$this->a->id] === 600000 && $t[$this->b->id] === 360000)
            ->assertViewHas('matrix', fn ($m) => $m[$rent][$this->a->id]['total'] === 500000 && $m[$store][$this->a->id] === ['total' => 20000, 'n' => 2]
                && ! isset($m[$store][$this->b->id]))
            ->assertSee('مصاريف داخل المحل')
            ->set('pending', true)
            ->assertViewHas('grand', 1059999)
            ->set('pending', false)
            ->call('drill', $store, $this->a->id)
            ->assertViewHas('details', fn ($d) => $d->total() === 2)
            ->set('branch', $this->b->id)
            ->assertViewHas('grand', 360000);

        $this->get(route('expenses.branches', ['branch' => 0]))->assertOk()->assertSee('TNT');
    }

    public function test_a_branch_manager_sees_only_their_branch(): void
    {
        $this->actingAsSuperAdmin();
        $this->expense($this->b, 'RENT', 300000);
        $this->actingAsRole('branch-manager', [$this->a]);

        $this->get(route('expenses.branches', ['branch' => $this->b->id]))->assertForbidden();
        $this->get(route('expenses.branches', ['branch' => 0]))->assertForbidden();
        Livewire::test(BranchExpenses::class)->set('branch', $this->a->id)->assertViewHas('grand', 0);
    }

    public function test_the_form_preselects_the_branch_register_for_cash_expenses(): void
    {
        $this->actingAsRole('branch-manager', [$this->a, $this->b]);

        $form = Livewire::test(ExpenseForm::class)->set('form.branch_id', (string) $this->a->id);
        $registerA = $form->get('form.cash_register_id');
        $this->assertNotSame('', $registerA);

        $form->set('form.branch_id', (string) $this->b->id);
        $this->assertNotSame($registerA, $form->get('form.cash_register_id'));

        $form->set('form.expense_category_id', (string) ExpenseCategory::where('code', 'STORE')->value('id'))
            ->set('form.description', 'Cleaning supplies')->set('form.amount', '150')
            ->call('save')->assertHasNoErrors();

        $expense = Expense::sole();
        $this->assertSame($this->b->id, $expense->branch_id);
        $this->assertSame('cash', $expense->payment_source);
        $this->assertSame((int) $form->get('form.cash_register_id'), $expense->cash_register_id);
    }
}
