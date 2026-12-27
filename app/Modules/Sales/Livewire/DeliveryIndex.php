<?php

namespace App\Modules\Sales\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Support\Money;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Sales\Enums\DeliveryStatus;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\DeliveryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Deliveries: invoices whose glasses have not been handed over yet (pending at the lab, or ready for
 * pickup), with what is still to be collected. Handing over records the remaining payment in the same step.
 */
#[Title('Deliveries')]
class DeliveryIndex extends Component
{
    use ExportsTable, WithPagination;

    /** open (pending + ready) | pending | ready | overdue | delivered */
    #[Url]
    public string $tab = 'open';

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $branch = null;

    /** Invoice being handed over (delivery form open). */
    #[Locked]
    public ?int $delivering = null;

    /** Idempotency key of the payment collected on delivery. */
    #[Locked]
    public string $paymentUuid = '';

    public array $delivery = ['amount' => '', 'method' => 'cash', 'reference' => '', 'allow_balance' => false];

    public bool $showDeliver = false;

    public function mount(BranchAccess $access): void
    {
        $this->authorize('sales.view');
        $this->branch ??= $access->current();
        if (! in_array($this->tab, ['open', 'pending', 'ready', 'overdue', 'delivered'], true)) {
            $this->tab = 'open';
        }
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'branch'], true)) {
            $this->resetPage();
        }
    }

    public function markReady(int $saleId, DeliveryService $deliveries): void
    {
        $deliveries->markReady($this->sale($saleId));
        $this->dispatch('toast', message: __('Marked ready for pickup.'));
    }

    public function reschedule(int $saleId, string $date, DeliveryService $deliveries): void
    {
        $deliveries->reschedule($this->sale($saleId), $date !== '' ? $date : null);
        $this->dispatch('toast', message: __('Delivery date updated.'));
    }

    public function startDelivery(int $saleId): void
    {
        $this->authorize('sales.deliver');
        $sale = $this->sale($saleId);
        $this->resetErrorBag();
        $this->delivering = $sale->id;
        $this->paymentUuid = (string) Str::uuid();
        $canCollect = auth()->user()->can('payments.record');
        $this->delivery = ['amount' => $canCollect ? Money::toDecimal(max(0, $sale->balanceDue())) : '', 'method' => 'cash', 'reference' => '', 'allow_balance' => false];
        $this->showDeliver = true;
    }

    public function deliver(DeliveryService $deliveries): void
    {
        $this->authorize('sales.deliver');
        abort_unless($this->delivering, 404);
        $data = $this->validate([
            'delivery.amount' => ['nullable', 'string', 'max:20'],
            'delivery.method' => ['required', Rule::in(PaymentMethod::valuesOf(PaymentMethod::tender()))],
            'delivery.reference' => ['nullable', 'string', 'max:100'],
            'delivery.allow_balance' => ['boolean'],
        ])['delivery'];
        $amount = auth()->user()->can('payments.record') ? trim((string) $data['amount']) : '';
        if ($amount !== '' && (! Money::isValid($amount) || Money::parse($amount) < 0)) {
            $this->addError('delivery.amount', __('Invalid amount.'));

            return;
        }

        $sale = $deliveries->deliver($this->sale($this->delivering), [
            'uuid' => $this->paymentUuid,
            'method' => $data['method'],
            'amount' => $amount === '' ? 0 : Money::parse($amount),
            'reference' => $data['reference'] ?: null,
        ], (bool) $data['allow_balance']);

        $this->delivering = null;
        $this->showDeliver = false;
        $this->paymentUuid = '';
        $this->dispatch('toast', message: __('Invoice :number delivered.', ['number' => $sale->invoice_number]));
    }

    private function sale(int $id): Sale
    {
        $sale = Sale::findOrFail($id);
        app(BranchAccess::class)->authorize($sale->branch_id);

        return $sale;
    }

    /** @return list<int> */
    private function branchIds(BranchAccess $access): array
    {
        if ($this->branch) {
            $access->authorize($this->branch);

            return [$this->branch];
        }
        abort_unless(auth()->user()->canAccessAllBranches(), 403);

        return $access->allowedIds();
    }

    protected function exportPermission(): string
    {
        return 'sales.view';
    }

    /** The invoices of the selected tab (open / overdue / delivered ...), branch-checked. */
    private function listQuery(BranchAccess $access): Builder
    {
        $branchIds = $this->branchIds($access);
        $today = today()->toDateString();

        return Sale::query()->whereIn('branch_id', $branchIds)
            ->whereIn('status', [SaleStatus::Completed->value, SaleStatus::PartiallyPaid->value])
            ->when($this->tab === 'open', fn ($q) => $q->whereIn('delivery_status', DeliveryStatus::open()))
            ->when(in_array($this->tab, ['pending', 'ready'], true), fn ($q) => $q->where('delivery_status', $this->tab))
            ->when($this->tab === 'overdue', fn ($q) => $q->whereIn('delivery_status', DeliveryStatus::open())
                ->whereNotNull('delivery_due_on')->where('delivery_due_on', '<', $today))
            // Delivered tab: invoices handed over later through this page (counter sales have no delivered_at).
            ->when($this->tab === 'delivered', fn ($q) => $q->where('delivery_status', DeliveryStatus::Delivered->value)->whereNotNull('delivered_at'))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($w) => $w->where('invoice_number', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->when($this->tab === 'delivered',
                fn ($q) => $q->latest('delivered_at')->latest('id'),
                fn ($q) => $q->orderByRaw('delivery_due_on IS NULL')->orderBy('delivery_due_on')->orderBy('sold_at'));
    }

    protected function exportSpec(): array
    {
        $delivered = $this->tab === 'delivered';
        $query = $this->listQuery(app(BranchAccess::class))
            ->with(['branch:id,code', 'customer:id,name,phone', 'deliverer:id,name', 'items:id,sale_id,product_name,quantity']);

        return [
            'title' => 'Deliveries',
            'meta' => [['open' => __('All pending deliveries'), 'pending' => __('Awaiting delivery'), 'ready' => __('Ready for pickup'), 'overdue' => __('Overdue deliveries'), 'delivered' => __('Delivered')][$this->tab] ?? ''],
            'columns' => [['Invoice'], ['Invoice date'], ['Branch'], ['Customer'], ['Phone'], ['Items'], ['Total', 'money'], ['Paid', 'money'], ['Remaining', 'money'],
                [$delivered ? 'Delivered on' : 'Delivery date'], ['Status']],
            'rows' => $this->exportRows($query, fn (Sale $s) => [
                $s->invoice_number, $s->sold_at?->format('Y-m-d'), $s->branch?->code, $s->customer?->name ?? __('Walk-in customer'), $s->customer?->phone,
                $s->items->map(fn ($i) => $i->product_name.($i->quantity > 1 ? ' ×'.$i->quantity : ''))->implode('، '),
                $s->total, $s->paid_amount - $s->refunded_amount, max(0, $s->balanceDue()),
                $delivered ? $s->delivered_at?->format('Y-m-d H:i') : $s->delivery_due_on?->toDateString(),
                $s->delivery_status->label(),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $branchIds = $this->branchIds($access);
        $today = today()->toDateString();
        $live = fn (): Builder => Sale::query()->whereIn('branch_id', $branchIds)
            ->whereIn('status', [SaleStatus::Completed->value, SaleStatus::PartiallyPaid->value]);
        $balance = 'CAST(total AS SIGNED) - CAST(returned_amount AS SIGNED) - CAST(paid_amount AS SIGNED) + CAST(refunded_amount AS SIGNED)';

        $open = $live()->whereIn('delivery_status', DeliveryStatus::open());
        $summary = [
            'pending' => (clone $open)->where('delivery_status', DeliveryStatus::Pending->value)->count(),
            'ready' => (clone $open)->where('delivery_status', DeliveryStatus::Ready->value)->count(),
            'overdue' => (clone $open)->whereNotNull('delivery_due_on')->where('delivery_due_on', '<', $today)->count(),
            'to_collect' => (int) (clone $open)->whereRaw("$balance > 0")->sum(DB::raw($balance)),
        ];

        $sales = $this->listQuery($access)
            ->with(['branch:id,code,name,name_en', 'customer:id,name,phone', 'deliverer:id,name', 'items:id,sale_id,product_name,quantity'])
            ->paginate(30);


        return view('livewire.sales.deliveries', [
            'sales' => $sales,
            'summary' => $summary,
            'branches' => $access->allowedBranches(activeOnly: false),
            'canAll' => auth()->user()->canAccessAllBranches(),
            'methods' => PaymentMethod::tender(),
            'current' => $this->delivering ? Sale::with('customer:id,name,phone')->find($this->delivering) : null,
        ]);
    }
}
