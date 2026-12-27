<?php

namespace App\Modules\Sales\Livewire;

use App\Models\User;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Customers\Services\CustomerLedger;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Invoices')]
class SaleIndex extends Component
{
    use ExportsTable, WithPagination;

    /** all | paid | remaining | cancelled */
    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $branch = null;

    #[Url]
    public string $status = '';

    #[Url]
    public string $payment = '';

    /** Cashier transaction history filter. */
    #[Url]
    public string $cashier = '';

    /** Paid by (cash, InstaPay, Vodafone Cash, ...). */
    #[Url]
    public string $method = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(BranchAccess $access): void
    {
        $this->authorize('sales.view');
        $this->branch ??= $access->current();
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'sales.view';
    }

    /** Branch-scoped, filtered invoices (no tab): shared by the screen, its tab counts and the export. */
    private function filteredQuery(BranchAccess $access)
    {
        $branchIds = $this->branch ? [$this->branch] : $access->allowedIds();
        if ($this->branch) {
            $access->authorize($this->branch);
        } else {
            abort_unless(auth()->user()->canAccessAllBranches(), 403);
        }
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return Sale::query()
            ->whereIn('branch_id', $branchIds)
            ->where('status', '!=', SaleStatus::Draft->value)
            ->when($this->search !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($w) => $w->where('invoice_number', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->payment !== '', fn ($q) => $q->where('payment_status', $this->payment))
            ->when(ctype_digit($this->cashier), fn ($q) => $q->where('cashier_id', (int) $this->cashier))
            ->when(PaymentMethod::tryFrom($this->method), fn ($q, PaymentMethod $m) => $q->whereHas('allocations.payment',
                fn ($p) => $p->where('method', $m->value)->where('direction', 'in')))
            ->when($date($this->from), fn ($q, $d) => $q->where('sold_at', '>=', $d.' 00:00:00'))
            ->when($date($this->to), fn ($q, $d) => $q->where('sold_at', '<=', $d.' 23:59:59'));
    }

    /** Applies the selected tab (all / settled / balance due / cancelled). */
    private function tabbed($query, string $tab)
    {
        $balance = 'CAST(total AS SIGNED) - CAST(returned_amount AS SIGNED) - CAST(paid_amount AS SIGNED) + CAST(refunded_amount AS SIGNED)';
        $open = CustomerLedger::OPEN_STATUSES;

        return $query
            ->when($tab === 'paid', fn ($q) => $q->whereIn('status', $open)->whereRaw("($balance) <= 0"))
            ->when($tab === 'remaining', fn ($q) => $q->whereIn('status', $open)->whereRaw("($balance) > 0"))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', SaleStatus::Cancelled->value));
    }

    private function currentTab(): string
    {
        return in_array($this->tab, ['paid', 'remaining', 'cancelled'], true) ? $this->tab : 'all';
    }

    protected function exportSpec(): array
    {
        $query = $this->tabbed($this->filteredQuery(app(BranchAccess::class)), $this->currentTab())
            ->with(['branch:id,code,name,name_en', 'customer:id,name,phone', 'cashier:id,name', 'allocations.payment:id,method,direction'])
            ->latest('sold_at')->latest('id');

        return [
            'title' => 'Invoices',
            'meta' => array_filter([
                __('Tab').': '.['all' => __('All invoices'), 'paid' => __('Settled'), 'remaining' => __('With balance due'), 'cancelled' => __('Cancelled')][$this->currentTab()],
                $this->from !== '' || $this->to !== '' ? __('Period').': '.($this->from ?: '…').' → '.($this->to ?: '…') : null,
                $this->search !== '' ? __('Search').': '.$this->search : null,
            ]),
            'columns' => [['Invoice'], ['Date'], ['Branch'], ['Customer'], ['Phone'], ['Cashier'], ['Status'], ['Payment status'],
                ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money'], ['Payment method']],
            'rows' => $this->exportRows($query, fn (Sale $s) => [
                $s->invoice_number,
                $s->sold_at?->format('Y-m-d H:i'),
                $s->branch?->code,
                $s->customer?->name ?? __('Walk-in customer'),
                $s->customer?->phone,
                $s->cashier?->name,
                $s->status->label(),
                $s->status->value === 'cancelled' ? '—' : ($s->payment_status->value === 'paid' ? __('Paid in full') : $s->payment_status->label()),
                $s->total,
                $s->paid_amount - $s->refunded_amount,
                $s->status->value === 'cancelled' ? 0 : $s->balanceDue(),
                $s->allocations->pluck('payment')->filter(fn ($p) => $p && $p->direction === 'in')->map(fn ($p) => $p->method->label())->unique()->implode('، '),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $branchIds = $this->branch ? [$this->branch] : $access->allowedIds();
        $balance = 'CAST(total AS SIGNED) - CAST(returned_amount AS SIGNED) - CAST(paid_amount AS SIGNED) + CAST(refunded_amount AS SIGNED)';
        $open = CustomerLedger::OPEN_STATUSES;
        $tab = $this->currentTab();

        $filtered = $this->filteredQuery($access);

        // Counts for the tabs follow the other filters (search, branch, dates...) but not the tab itself.
        $in = implode(',', array_fill(0, count($open), '?'));
        $row = (clone $filtered)->toBase()->selectRaw(
            "COUNT(*) as total_all,
            COALESCE(SUM(CASE WHEN status IN ($in) AND ($balance) <= 0 THEN 1 ELSE 0 END),0) as paid,
            COALESCE(SUM(CASE WHEN status IN ($in) AND ($balance) > 0 THEN 1 ELSE 0 END),0) as remaining,
            COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END),0) as cancelled",
            [...$open, ...$open]
        )->first();
        $counts = ['all' => (int) $row->total_all, 'paid' => (int) $row->paid, 'remaining' => (int) $row->remaining, 'cancelled' => (int) $row->cancelled];

        $sales = $this->tabbed(clone $filtered, $tab)
            ->with(['branch:id,code,name,name_en', 'customer:id,name,phone', 'cashier:id,name', 'allocations.payment:id,method,direction'])
            ->latest('sold_at')->latest('id')
            ->paginate(30);

        return view('livewire.sales.index', [
            'sales' => $sales,
            'counts' => $counts,
            'tab' => $tab,
            'branches' => $access->allowedBranches(activeOnly: false),
            'statuses' => array_diff_key(SaleStatus::options(), ['draft' => 1]),
            'paymentStatuses' => PaymentStatus::options(),
            'methods' => PaymentMethod::options(),
            'cashiers' => User::query()->whereIn('id', Sale::query()->select('cashier_id')->whereIn('branch_id', $branchIds)->distinct())
                ->orderBy('name')->get(['id', 'name']),
            'canAll' => auth()->user()->canAccessAllBranches(),
        ]);
    }
}
