<?php

namespace App\Modules\Inventory\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockTransfer;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Stock transfers')]
class TransferIndex extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('transfers.view');
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'transfers.view';
    }

    private function query(BranchAccess $access)
    {
        $ids = $access->allowedIds();

        return StockTransfer::query()
            ->withSum('items as units', 'quantity')
            ->where(fn ($q) => $q->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where('number', 'like', '%'.$this->search.'%'))
            ->latest('id');
    }

    protected function exportSpec(): array
    {
        return [
            'title' => 'Stock transfers',
            'columns' => [['Number'], ['From'], ['To'], ['Units', 'int'], ['Status'], ['Created by'], ['Date']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with(['fromBranch:id,code,name,name_en', 'toBranch:id,code,name,name_en', 'creator:id,name']),
                fn (StockTransfer $t) => [
                    $t->number, $t->fromBranch?->displayName(), $t->toBranch?->displayName(), (int) $t->units, $t->status->label(),
                    $t->creator?->name, $t->created_at?->format('Y-m-d H:i'),
                ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        return view('livewire.inventory.transfers.index', [
            'transfers' => $this->query($access)->with(['fromBranch:id,code,name,name_en', 'toBranch:id,code,name,name_en', 'creator:id,name'])->paginate(25),
            'statuses' => TransferStatus::options(),
        ]);
    }
}
