<?php

namespace App\Livewire;

use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\Money;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\Treasury\Services\TreasuryService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\Inventory;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Sales\Enums\DeliveryStatus;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SalesReport;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Dashboard')]
class Dashboard extends Component
{
    /** Quick expense typed on the dashboard (always today, from the branch drawer or a wallet). */
    public array $expense = ['expense_category_id' => '', 'description' => '', 'amount' => '', 'payment_source' => 'cash'];

    #[Locked]
    public string $expenseUuid = '';

    public function mount(): void
    {
        $this->authorize('dashboard.view');
        $this->expenseUuid = (string) Str::uuid();
    }

    /** Save an expense for the current branch. It is posted straight away (no approval step). */
    public function saveExpense(ExpenseService $service, BranchAccess $access, TreasuryService $treasury): void
    {
        $this->authorize('expenses.create');
        abort_unless(Features::enabled('expenses'), 404);
        $branchId = $access->currentOperational();
        if (! $branchId) {
            throw ValidationException::withMessages(['expense.amount' => __('No branch assigned.')]);
        }
        $this->validate([
            'expense.expense_category_id' => ['required', 'integer'],
            'expense.description' => ['required', 'string', 'max:255'],
            'expense.amount' => ['required', 'string', 'max:20'],
            'expense.payment_source' => ['required', 'in:cash,instapay,vodafone_cash'],
        ]);
        $amount = trim($this->expense['amount']);
        if (! Money::isValid($amount) || Money::parse($amount) <= 0) {
            throw ValidationException::withMessages(['expense.amount' => __('Invalid amount.')]);
        }
        try {
            $saved = $service->save([
                'branch_id' => $branchId,
                'expense_category_id' => (int) $this->expense['expense_category_id'],
                'expense_date' => today()->toDateString(),
                'description' => $this->expense['description'],
                'amount' => Money::parse($amount),
                'payment_source' => $this->expense['payment_source'],
                'cash_register_id' => $this->expense['payment_source'] === 'cash' ? $treasury->defaultRegister($branchId)->id : null,
                'uuid' => $this->expenseUuid,
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['expense.'.$k => $m])->all());
        }
        $this->expense = ['expense_category_id' => '', 'description' => '', 'amount' => '', 'payment_source' => 'cash'];
        $this->expenseUuid = (string) Str::uuid();
        $this->dispatch('toast', message: __('Expense :number saved.', ['number' => $saved->number]));
    }

    /** Collect the whole drawer of a branch into its safe. */
    public function collectDrawer(int $branchId, TreasuryService $treasury): void
    {
        $this->authorize('cash.manage');
        abort_unless(Features::enabled('cash'), 404);
        $movement = $treasury->collect($branchId);
        $this->dispatch('toast', message: __('Collected :amount into the branch safe.', ['amount' => money($movement->amount)]));
    }
    public function render(BranchAccess $branches)
    {
        $current = $branches->current();
        $ids = $current > 0 ? [$current] : $branches->allowedIds();
        $user = auth()->user();

        $stats = [
            'products' => Product::where('is_active', true)->count(),
            'units' => (int) Inventory::whereIn('branch_id', $ids)->sum('quantity'),
            'low' => Inventory::whereIn('branch_id', $ids)->lowStock()->count(),
            'transfers' => StockTransfer::whereIn('status', [TransferStatus::Pending->value, TransferStatus::Approved->value, TransferStatus::Dispatched->value])
                ->where(fn ($q) => $q->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids))->count(),
        ];

        $sales = null;
        if ($user->can('reports.financial')) {
            $sales = app(SalesReport::class)->summary($ids, today()->startOfDay(), now());
        }

        $byBranch = Inventory::query()
            ->join('branches', 'branches.id', '=', 'inventory.branch_id')
            ->whereIn('inventory.branch_id', $ids)
            ->groupBy('branches.id', 'branches.name', 'branches.name_en')
            ->select('branches.id', 'branches.name', 'branches.name_en',
                DB::raw('SUM(inventory.quantity) as units'),
                DB::raw('SUM(CASE WHEN inventory.min_stock_level > 0 AND inventory.quantity <= inventory.min_stock_level THEN 1 ELSE 0 END) as low'))
            ->get();

        $lowStock = Inventory::with(['product:id,name,name_en,sku', 'branch:id,name,name_en,code'])
            ->whereIn('branch_id', $ids)->lowStock()
            ->orderBy('quantity')->limit(8)->get();

        // Glasses waiting to be handed over (Deliveries page).
        $deliveries = null;
        if ($user->can('sales.view')) {
            $open = Sale::whereIn('branch_id', $ids)->whereIn('status', [SaleStatus::Completed->value, SaleStatus::PartiallyPaid->value])
                ->whereIn('delivery_status', DeliveryStatus::open());
            $deliveries = [
                'open' => (clone $open)->count(),
                'ready' => (clone $open)->where('delivery_status', DeliveryStatus::Ready->value)->count(),
                'overdue' => (clone $open)->whereNotNull('delivery_due_on')->where('delivery_due_on', '<', today()->toDateString())->count(),
            ];
        }

        $recent = $user->can('inventory.view-movements')
            ? InventoryTransaction::with(['product:id,name,name_en,sku', 'branch:id,name,name_en,code', 'user:id,name'])
                ->whereIn('branch_id', $ids)->latest('id')->limit(8)->get()
            : collect();

        // Cash in the drawer today (carried over from yesterday unless collected) and the branch safe.
        $drawers = [];
        if (Features::enabled('cash') && $user->canany(['cash.view', 'cash.manage', 'cash.shift'])) {
            $treasury = app(TreasuryService::class);
            foreach ($branches->allowedBranches() as $b) {
                if (in_array($b->id, $ids, true)) {
                    $drawers[$b->id] = ['branch' => $b] + $treasury->drawerPosition($b->id);
                }
            }
        }

        $expenseForm = null;
        $expenseBranch = $branches->currentOperational();
        if (Features::enabled('expenses') && $user->can('expenses.create') && $expenseBranch) {
            $expenseForm = [
                'branch' => $branches->allowedBranches()->firstWhere('id', $expenseBranch),
                'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
                'today' => (int) Expense::where('branch_id', $expenseBranch)->where('status', 'approved')->whereDate('expense_date', today())->sum('total'),
            ];
        }

        return view('livewire.dashboard', compact('stats', 'byBranch', 'lowStock', 'recent', 'sales', 'deliveries', 'drawers', 'expenseForm'));
    }
}
