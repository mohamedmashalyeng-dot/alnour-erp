<?php

namespace App\Modules\Suppliers\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Support\Money;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Suppliers\Services\SupplierLedger;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class SupplierShow extends Component
{
    use ExportsTable;

    #[Locked]
    public int $supplierId;

    #[Locked]
    public string $paymentUuid = '';

    #[Url]
    public string $tab = 'statement';

    public array $payment = ['method' => 'bank_transfer', 'amount' => '', 'reference' => '', 'branch_id' => ''];

    public function mount(Supplier $supplier, BranchAccess $access): void
    {
        $this->authorize('suppliers.view');
        $this->supplierId = $supplier->id;
        $this->paymentUuid = (string) Str::uuid();
        $this->payment['branch_id'] = (string) $access->currentOperational();
    }

    public function pay(PaymentService $payments, BranchAccess $access): void
    {
        $this->authorize('supplier-payments.record');
        $data = $this->validate([
            'payment.method' => ['required', Rule::in(PaymentMethod::valuesOf(PaymentMethod::tender()))],
            'payment.amount' => ['required', 'string', 'max:20'],
            'payment.reference' => ['nullable', 'string', 'max:100'],
            'payment.branch_id' => ['required', 'integer'],
        ])['payment'];
        if (! Money::isValid($data['amount']) || Money::parse($data['amount']) <= 0) {
            $this->addError('payment.amount', __('Invalid amount.'));

            return;
        }
        $branch = $access->authorizeOperational((int) $data['branch_id']);
        $payments->paySupplierOnAccount(Supplier::findOrFail($this->supplierId), $branch, PaymentMethod::from($data['method']), Money::parse($data['amount']), [
            'uuid' => $this->paymentUuid,
            'reference' => $data['reference'] ?: null,
        ]);
        $this->paymentUuid = (string) Str::uuid();
        $this->payment['amount'] = '';
        $this->payment['reference'] = '';
        $this->dispatch('toast', message: __('Payment recorded.'));
    }

    protected function exportPermission(): string
    {
        return 'suppliers.view';
    }

    protected function exportSpec(): array
    {
        $supplier = Supplier::findOrFail($this->supplierId);

        if ($this->tab === 'statement') {
            abort_unless(auth()->user()->can('reports.financial') || auth()->user()->can('supplier-payments.record'), 403);
            $statement = app(SupplierLedger::class)->statement($supplier);

            return [
                'title' => 'Supplier statement',
                'meta' => array_filter([$supplier->name, $supplier->company_name]),
                'columns' => [['Date'], ['Reference'], ['Description'], ['Paid', 'money'], ['Purchases', 'money'], ['Balance', 'money']],
                'rows' => $this->statementRows($statement),
                'totals' => [null, null, __('Closing balance'), null, null, $statement['closing']],
            ];
        }

        $query = PurchaseOrder::with('branch:id,code')->where('supplier_id', $supplier->id)
            ->whereIn('branch_id', app(BranchAccess::class)->allowedIds())->latest('id');

        return [
            'title' => 'Purchase orders',
            'meta' => array_filter([$supplier->name, $supplier->company_name]),
            'columns' => [['Number'], ['Date'], ['Supplier invoice'], ['Branch'], ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money'], ['Status']],
            'rows' => $this->exportRows($query, fn (PurchaseOrder $po) => [
                $po->number, $po->order_date?->format('Y-m-d'), $po->supplier_invoice_number, $po->branch?->code,
                $po->total, $po->paid_amount, $po->total - $po->paid_amount, $po->status->label(),
            ]),
        ];
    }

    /** Statement rows shared by the customer and supplier exports. */
    private function statementRows(array $statement): array
    {
        $rows = [[null, null, __('Opening balance'), null, null, $statement['opening']]];
        foreach ($statement['rows'] as $row) {
            $rows[] = [$row['date']->format('Y-m-d H:i'), $row['reference'], $row['description'], $row['debit'] ?: null, $row['credit'] ?: null, $row['balance']];
        }

        return $rows;
    }

    public function render(SupplierLedger $ledger, BranchAccess $access)
    {
        $supplier = Supplier::findOrFail($this->supplierId);
        $canFinance = auth()->user()->can('reports.financial') || auth()->user()->can('supplier-payments.record');

        return view('livewire.suppliers.show', [
            'supplier' => $supplier,
            'totals' => $ledger->totals($supplier),
            'statement' => $canFinance && $this->tab === 'statement' ? $ledger->statement($supplier) : null,
            'orders' => PurchaseOrder::with('branch:id,code')->where('supplier_id', $supplier->id)->whereIn('branch_id', $access->allowedIds())->latest('id')->limit(50)->get(),
            'canFinance' => $canFinance,
            'branches' => $access->allowedBranches(),
        ])->title($supplier->name);
    }
}
