<?php

namespace App\Modules\Expenses\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Branches\Models\Branch;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Expenses of every branch in detail: category × branch (rent, electricity, in-store expenses, ...),
 * month × branch, and the expense lines behind any cell.
 */
#[Title('Branch expenses')]
class BranchExpenses extends Component
{
    use ExportsTable;

    use ReportFilters, WithPagination;

    /** Also count expenses still awaiting approval (approved ones only by default). */
    #[Url]
    public bool $pending = false;

    /** Detail list filter (a clicked cell). */
    #[Url]
    public string $category = '';

    #[Url]
    public string $detailBranch = '';

    public function mount(): void
    {
        $this->authorize('expenses.view');
        $this->initFilters();
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function drill(?int $categoryId, ?int $branchId): void
    {
        $this->category = $categoryId ? (string) $categoryId : '';
        $this->detailBranch = $branchId ? (string) $branchId : '';
        $this->resetPage();
    }

    private function base(array $branchIds): Builder
    {
        return Expense::query()->whereIn('expenses.branch_id', $branchIds)
            ->whereBetween('expenses.expense_date', [$this->fromDate(), $this->toDate()])
            ->whereIn('expenses.status', $this->pending ? ['approved', 'submitted'] : ['approved']);
    }

    protected function exportPermission(): string
    {
        return 'expenses.view';
    }

    /** Category x branch totals (what the first table shows). */
    protected function exportSpec(): array
    {
        $ids = $this->branchIds();
        $branches = Branch::whereIn('id', $ids)->orderBy('code')->get(['id', 'code', 'name', 'name_en']);
        $matrix = [];
        foreach ($this->base($ids)->groupBy('expenses.expense_category_id', 'expenses.branch_id')
            ->selectRaw('expenses.expense_category_id as category_id, expenses.branch_id, SUM(expenses.total) as total')->get() as $c) {
            $matrix[(int) $c->category_id][(int) $c->branch_id] = (int) $c->total;
        }
        $categories = ExpenseCategory::whereIn('id', array_keys($matrix))->get()
            ->sortByDesc(fn ($cat) => array_sum($matrix[$cat->id]))->values();

        $rows = [];
        foreach ($categories as $cat) {
            $rows[] = [$cat->displayName(), ...$branches->map(fn ($b) => $matrix[$cat->id][$b->id] ?? 0)->all(), array_sum($matrix[$cat->id])];
        }
        $totals = $branches->map(fn ($b) => array_sum(array_map(fn ($row) => $row[$b->id] ?? 0, $matrix)))->all();

        return [
            'title' => 'Branch expenses',
            'meta' => [__('Period').': '.$this->fromDate().' → '.$this->toDate(), $this->pending ? __('Including requests awaiting approval') : __('Approved only')],
            'columns' => [['Category'], ...$branches->map(fn ($b) => [$b->code, 'money'])->all(), ['Total', 'money']],
            'rows' => $rows,
            'totals' => [__('Total'), ...$totals, array_sum($totals)],
        ];
    }

    public function render()
    {
        $ids = $this->branchIds();
        $branches = Branch::whereIn('id', $ids)->orderBy('code')->get(['id', 'code', 'name', 'name_en']);

        // category × branch
        $cells = $this->base($ids)
            ->groupBy('expenses.expense_category_id', 'expenses.branch_id')
            ->selectRaw('expenses.expense_category_id as category_id, expenses.branch_id, SUM(expenses.total) as total, COUNT(*) as n')
            ->get();
        $matrix = [];
        foreach ($cells as $c) {
            $matrix[(int) $c->category_id][(int) $c->branch_id] = ['total' => (int) $c->total, 'n' => (int) $c->n];
        }
        $categories = ExpenseCategory::whereIn('id', array_keys($matrix))->get()
            ->sortByDesc(fn ($cat) => array_sum(array_column($matrix[$cat->id], 'total')))->values();

        $branchTotals = [];
        foreach ($branches as $b) {
            $branchTotals[$b->id] = array_sum(array_map(fn ($row) => $row[$b->id]['total'] ?? 0, $matrix));
        }
        $grand = array_sum($branchTotals);

        // month × branch
        $month = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', expenses.expense_date)" : "DATE_FORMAT(expenses.expense_date, '%Y-%m')";
        $monthly = [];
        foreach ($this->base($ids)->groupByRaw($month.', expenses.branch_id')->selectRaw("$month as ym, expenses.branch_id, SUM(expenses.total) as total")->get() as $r) {
            $monthly[$r->ym][(int) $r->branch_id] = (int) $r->total;
        }
        krsort($monthly);

        $details = $this->base($ids)
            ->with(['category', 'branch:id,code', 'cashRegister:id,name'])
            ->when(ctype_digit($this->category), fn ($q) => $q->where('expenses.expense_category_id', (int) $this->category))
            ->when(ctype_digit($this->detailBranch) && in_array((int) $this->detailBranch, $ids, true), fn ($q) => $q->where('expenses.branch_id', (int) $this->detailBranch))
            ->latest('expense_date')->latest('id')->paginate(25);

        return view('livewire.expenses.branches', [
            'branches' => $branches,
            'categories' => $categories,
            'matrix' => $matrix,
            'branchTotals' => $branchTotals,
            'grand' => $grand,
            'monthly' => $monthly,
            'details' => $details,
            'detailCategory' => ctype_digit($this->category) ? ExpenseCategory::find((int) $this->category) : null,
            'detailBranchModel' => ctype_digit($this->detailBranch) ? $branches->firstWhere('id', (int) $this->detailBranch) : null,
        ] + $this->filterData());
    }
}
