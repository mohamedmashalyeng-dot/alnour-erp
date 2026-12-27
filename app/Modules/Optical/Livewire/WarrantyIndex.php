<?php

namespace App\Modules\Optical\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Optical\Models\Warranty;
use App\Modules\Optical\Models\WarrantyClaim;
use App\Modules\Optical\Services\WarrantyService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Warranty lookup (invoice, customer, phone, product) and the claims workflow. */
#[Title('Warranties & claims')]
class WarrantyIndex extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $tab = 'warranties';

    #[Url]
    public string $search = '';

    #[Url]
    public string $claimStatus = 'open';

    #[Locked]
    public ?int $claimFor = null;

    public string $issue = '';

    /** @var array<int, array{resolution:string, notes:string}> */
    public array $decision = [];

    public function mount(): void
    {
        $this->authorize('warranty.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function startClaim(int $id): void
    {
        $this->authorize('warranty.claims');
        $this->claimFor = $id;
        $this->issue = '';
    }

    public function openClaim(WarrantyService $service): void
    {
        try {
            $claim = $service->openClaim(Warranty::findOrFail($this->claimFor), $this->issue);
        } catch (ValidationException $e) {
            $this->addError('issue', collect($e->errors())->flatten()->first());

            return;
        }
        $this->claimFor = null;
        $this->dispatch('toast', message: __('Claim :number opened.', ['number' => $claim->number]));
    }

    public function decide(int $id, bool $approve, WarrantyService $service): void
    {
        $d = $this->decision[$id] ?? ['resolution' => '', 'notes' => ''];
        try {
            $service->decide(WarrantyClaim::findOrFail($id), $approve, ($d['resolution'] ?? '') ?: null, ($d['notes'] ?? '') ?: null);
        } catch (ValidationException $e) {
            $this->addError("claim.$id", collect($e->errors())->flatten()->first());

            return;
        }
        $this->dispatch('toast', message: $approve ? __('Claim approved.') : __('Claim rejected.'));
    }

    public function resolve(int $id, WarrantyService $service): void
    {
        try {
            $service->resolve(WarrantyClaim::findOrFail($id), ($this->decision[$id]['notes'] ?? '') ?: null);
        } catch (ValidationException $e) {
            $this->addError("claim.$id", collect($e->errors())->flatten()->first());

            return;
        }
        $this->dispatch('toast', message: __('Claim resolved.'));
    }

    protected function exportPermission(): string
    {
        return 'warranty.view';
    }

    private function warrantyQuery(BranchAccess $access)
    {
        $term = trim($this->search);
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return Warranty::query()->whereIn('branch_id', $access->allowedIds())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('sale', fn ($s) => $s->where('invoice_number', 'like', $like))
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like))))
            ->latest('id');
    }

    private function claimQuery(BranchAccess $access)
    {
        return WarrantyClaim::query()->whereIn('branch_id', $access->allowedIds())
            ->when($this->claimStatus !== '', fn ($q) => $q->where('status', $this->claimStatus))->latest('id');
    }

    protected function exportSpec(): array
    {
        $access = app(BranchAccess::class);
        if ($this->tab === 'claims') {
            return [
                'title' => 'Warranty claims',
                'columns' => [['Number'], ['Invoice'], ['Product'], ['Customer'], ['Phone'], ['Issue'], ['Created by'], ['Date'], ['Status']],
                'rows' => $this->exportRows($this->claimQuery($access)->with(['warranty.product:id,name,sku', 'warranty.customer:id,name,phone', 'warranty.sale:id,invoice_number', 'creator:id,name']),
                    fn (WarrantyClaim $c) => [
                        $c->number, $c->warranty?->sale?->invoice_number, $c->warranty?->product?->name, $c->warranty?->customer?->name, $c->warranty?->customer?->phone,
                        $c->issue, $c->creator?->name, $c->created_at?->format('Y-m-d'), __('claim.'.$c->status),
                    ]),
            ];
        }

        return [
            'title' => 'Warranties',
            'columns' => [['Product'], ['SKU'], ['Customer'], ['Phone'], ['Invoice'], ['Qty', 'int'], ['From'], ['Until'], ['Status']],
            'rows' => $this->exportRows($this->warrantyQuery($access)->with(['sale:id,invoice_number', 'product:id,name,sku', 'customer:id,name,phone']), fn (Warranty $w) => [
                $w->product?->name, $w->product?->sku, $w->customer?->name ?? __('Walk-in customer'), $w->customer?->phone, $w->sale?->invoice_number,
                $w->quantity, $w->starts_on?->toDateString(), $w->ends_on?->toDateString(), $w->status === 'void' ? __('Void') : ($w->isValidOn() ? __('Valid') : __('Expired')),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        return view('livewire.optical.warranties', [
            'warranties' => $this->tab === 'warranties' ? $this->warrantyQuery($access)->with(['sale:id,invoice_number', 'product:id,name,sku', 'customer:id,name,phone', 'branch:id,code'])->paginate(25) : null,
            'claims' => $this->tab === 'claims' ? $this->claimQuery($access)->with(['warranty.product:id,name,sku', 'warranty.customer:id,name,phone', 'warranty.sale:id,invoice_number', 'branch:id,code', 'creator:id,name', 'decider:id,name'])->paginate(25) : null,
        ]);
    }
}
