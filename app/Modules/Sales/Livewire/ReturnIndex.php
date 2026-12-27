<?php

namespace App\Modules\Sales\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Sales\Enums\SaleReturnStatus;
use App\Modules\Sales\Models\SaleReturn;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Returns & exchanges')]
class ReturnIndex extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('returns.create');
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'returns.create';
    }

    private function query(BranchAccess $access)
    {
        return SaleReturn::query()
            ->whereIn('branch_id', $access->allowedIds())
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$this->search.'%')
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_number', 'like', '%'.$this->search.'%'))))
            ->latest('id');
    }

    protected function exportSpec(): array
    {
        return [
            'title' => 'Returns & exchanges',
            'columns' => [['Number'], ['Invoice'], ['Date'], ['Branch'], ['Customer'], ['Type'], ['Credit', 'money'], ['Refunded', 'money'], ['Status']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with(['sale:id,invoice_number', 'customer:id,name', 'branch:id,code']), fn (SaleReturn $r) => [
                $r->number, $r->sale?->invoice_number, $r->created_at?->format('Y-m-d H:i'), $r->branch?->code,
                $r->customer?->name ?? __('Walk-in customer'), $r->type === 'exchange' ? __('Exchange') : __('Return'),
                $r->total, $r->refunded_amount + $r->exchange_credit_used, $r->status->label(),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $returns = $this->query($access)->with(['sale:id,invoice_number', 'customer:id,name', 'branch:id,code', 'user:id,name'])->paginate(25);

        return view('livewire.sales.returns.index', ['returns' => $returns, 'statuses' => SaleReturnStatus::options()]);
    }
}
