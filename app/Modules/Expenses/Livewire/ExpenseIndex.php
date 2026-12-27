<?php

namespace App\Modules\Expenses\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Expense register + report by category and branch. */
#[Title('Expenses')]
class ExpenseIndex extends Component
{
    use ExportsTable;

    use ReportFilters, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $category = '';

    public function mount(): void
    {
        $this->authorize('expenses.view');
        $this->initFilters();
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'expenses.view';
    }

    private function baseQuery(): Builder
    {
        return Expense::query()->whereIn('branch_id', $this->branchIds())
            ->whereBetween('expense_date', [$this->fromDate(), $this->toDate()])
            ->when($this->category !== '', fn ($q) => $q->where('expense_category_id', (int) $this->category));
    }

    protected function exportSpec(): array
    {
        $query = $this->baseQuery()->with(['category', 'branch:id,code', 'creator:id,name'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('expense_date')->latest('id');

        return [
            'title' => 'Expenses',
            'meta' => [__('Period').': '.$this->fromDate().' → '.$this->toDate()],
            'columns' => [['Number'], ['Date'], ['Branch'], ['Category'], ['Description'], ['Total', 'money'], ['Created by'], ['Status']],
            'rows' => $this->exportRows($query, fn (Expense $e) => [
                $e->number, $e->expense_date?->format('Y-m-d'), $e->branch?->code, $e->category?->displayName(), $e->description,
                $e->total, $e->creator?->name, __('expense.'.$e->status),
            ]),
        ];
    }

    public function render()
    {
        $ids = $this->branchIds();
        $base = $this->baseQuery();

        $byCategory = (clone $base)->where('status', 'approved')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->groupBy('expense_categories.id', 'expense_categories.name', 'expense_categories.name_en')
            ->selectRaw('expense_categories.name, expense_categories.name_en, SUM(expenses.amount) as amount, COUNT(*) as n')
            ->orderByDesc('amount')->get();

        return view('livewire.expenses.index', [
            'expenses' => (clone $base)->with(['category', 'branch:id,code', 'creator:id,name'])
                ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
                ->latest('expense_date')->latest('id')->paginate(30),
            'byCategory' => $byCategory,
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'pendingCount' => Expense::whereIn('branch_id', $ids)->where('status', 'submitted')->count(),
        ] + $this->filterData());
    }
}
