<?php

namespace App\Modules\Imports\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Imports\Models\LegacyRecord;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Read-only browser for the history imported from the old Excel workbooks.
 */
#[Title('Archive')]
class LegacyArchive extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $kind = 'invoice';

    #[Url]
    public string $search = '';

    #[Url]
    public string $branch = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('archive.view');
        if (! in_array($this->kind, LegacyRecord::KINDS, true)) {
            $this->kind = 'invoice';
        }
    }

    public function updating($name): void
    {
        if (in_array($name, ['kind', 'search', 'branch', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    private function query(BranchAccess $access): Builder
    {
        $q = LegacyRecord::query()->where('kind', $this->kind);
        // branch isolation: records without a branch (e.g. supplier sheets) are visible to everyone allowed here
        if (! auth()->user()->canAccessAllBranches()) {
            $ids = $access->allowedIds();
            $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids));
        }
        if ($this->branch !== '') {
            $q->where('branch_id', (int) $this->branch);
        }
        if ($this->from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from)) {
            $q->where('occurred_on', '>=', $this->from);
        }
        if ($this->to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to)) {
            $q->where('occurred_on', '<=', $this->to);
        }
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $digits = preg_replace('/\D/', '', $term);
            $q->where(function ($w) use ($like, $term, $digits) {
                $w->where('party_name', 'like', $like)->orWhere('reference', $term)->orWhere('frame_code', 'like', $like)
                    ->orWhere('operation', 'like', $like)->orWhere('details', 'like', $like);
                if (strlen($digits) >= 4) {
                    $w->orWhere('phone', 'like', '%'.$digits.'%');
                }
            });
        }

        return $q;
    }

    protected function exportPermission(): string
    {
        return 'archive.view';
    }

    /** One layout for every archive kind (empty cells where a kind has no such field). Prescription text is left out. */
    protected function exportSpec(): array
    {
        $kinds = ['invoice' => __('Invoices'), 'delivery' => __('Deliveries'), 'expense' => __('Expenses'), 'supplier_withdrawal' => __('Suppliers'), 'lens_order' => __('Lens orders')];

        return [
            'title' => 'Archive',
            'meta' => array_filter([$kinds[$this->kind] ?? null]),
            'columns' => [['Date'], ['Branch'], ['Reference'], ['Customer'], ['Phone'], ['Operation'], ['Frame code'], ['Lenses'], ['Details'], ['Cash box'], ['Quantity', 'num'], ['Amount', 'money'], ['Paid', 'money']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with(['branch:id,name,name_en', 'supplier:id,name'])->orderByDesc('occurred_on')->orderByDesc('id'),
                fn (LegacyRecord $r) => [
                    $r->occurred_on?->toDateString(), $r->branch?->displayName(), $r->reference, $r->supplier?->name ?? $r->party_name, $r->phone, $r->operation,
                    $r->frame_code, trim($r->lenses.' '.$r->lens_quality), $r->details, $r->payment_method, $r->quantity, $r->amount, $r->paid,
                ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $q = $this->query($access);
        $totals = (clone $q)->selectRaw('count(*) as n, sum(amount) as amount, sum(paid) as paid, sum(quantity) as qty, min(occurred_on) as first, max(occurred_on) as last')->first();
        $counts = LegacyRecord::query()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return view('livewire.imports.archive', [
            'records' => $q->with(['branch:id,name,name_en', 'customer:id,name', 'supplier:id,name'])->orderByDesc('occurred_on')->orderByDesc('id')->paginate(30),
            'totals' => $totals,
            'counts' => $counts,
            'branches' => $access->allowedBranches(null, false),
        ]);
    }
}
