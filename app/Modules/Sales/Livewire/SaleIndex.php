<?php

namespace App\Modules\Sales\Livewire;

use App\Models\User;
use App\Modules\Branches\Services\BranchAccess;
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
    use WithPagination;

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

    public function render(BranchAccess $access)
    {
        $branchIds = $this->branch ? [$this->branch] : $access->allowedIds();
        if ($this->branch) {
            $access->authorize($this->branch);
        } else {
            abort_unless(auth()->user()->canAccessAllBranches(), 403);
        }
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        $balance = 'total - returned_amount - paid_amount + refunded_amount';
        $open = CustomerLedger::OPEN_STATUSES;
        $tab = in_array($this->tab, ['paid', 'remaining', 'cancelled'], true) ? $this->tab : 'all';

        $filtered = Sale::query()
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

        $sales = (clone $filtered)
            ->with(['branch:id,code,name,name_en', 'customer:id,name,phone', 'cashier:id,name', 'allocations.payment:id,method,direction'])
            ->when($tab === 'paid', fn ($q) => $q->whereIn('status', $open)->whereRaw("($balance) <= 0"))
            ->when($tab === 'remaining', fn ($q) => $q->whereIn('status', $open)->whereRaw("($balance) > 0"))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', SaleStatus::Cancelled->value))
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
