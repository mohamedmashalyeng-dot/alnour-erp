<?php

namespace App\Modules\Purchasing\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Purchasing\Enums\PurchaseStatus;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Purchase orders')]
class PurchaseIndex extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $payment = '';

    public function mount(): void
    {
        $this->authorize('purchases.view');
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'purchases.view';
    }

    private function query(BranchAccess $access)
    {
        return PurchaseOrder::query()
            ->whereIn('branch_id', $access->allowedIds())
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$this->search.'%')
                ->orWhere('supplier_invoice_number', 'like', '%'.$this->search.'%')
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', '%'.$this->search.'%'))))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->payment !== '', fn ($q) => $q->where('payment_status', $this->payment))
            ->latest('id');
    }

    protected function exportSpec(): array
    {
        return [
            'title' => 'Purchase orders',
            'meta' => array_filter([$this->search !== '' ? __('Search').': '.$this->search : null]),
            'columns' => [['Number'], ['Date'], ['Supplier'], ['Supplier invoice'], ['Branch'], ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money'], ['Status'], ['Payment']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with(['supplier:id,name', 'branch:id,code']), fn (PurchaseOrder $po) => [
                $po->number, $po->order_date?->format('Y-m-d'), $po->supplier?->name, $po->supplier_invoice_number, $po->branch?->code,
                $po->total, $po->paid_amount, $po->total - $po->paid_amount, $po->status->label(), $po->payment_status->label(),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        return view('livewire.purchasing.index', [
            'orders' => $this->query($access)->with(['supplier:id,name', 'branch:id,code', 'creator:id,name'])->paginate(25),
            'statuses' => PurchaseStatus::options(),
            'paymentStatuses' => PaymentStatus::options(),
        ]);
    }
}
