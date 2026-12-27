<?php

namespace App\Modules\Customers\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Support\Money;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLedger;
use App\Modules\Imports\Models\LegacyRecord;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Customer profile: purchase history, statement and payment collection (allocated oldest-first).
 * Sales of branches the user cannot access are hidden from the history.
 */
class CustomerShow extends Component
{
    use ExportsTable, WithPagination;

    #[Locked]
    public int $customerId;

    #[Locked]
    public string $paymentUuid = '';

    #[Url]
    public string $tab = 'invoices';

    public array $payment = ['method' => 'cash', 'amount' => '', 'reference' => ''];

    public function mount(Customer $customer): void
    {
        $this->authorize('customers.view');
        $this->customerId = $customer->id;
        $this->paymentUuid = (string) Str::uuid();
    }

    public function collect(PaymentService $payments, BranchAccess $access): void
    {
        $this->authorize('payments.record');
        $data = $this->validate([
            'payment.method' => ['required', Rule::in(PaymentMethod::valuesOf(PaymentMethod::tender()))],
            'payment.amount' => ['required', 'string', 'max:20'],
            'payment.reference' => ['nullable', 'string', 'max:100'],
        ])['payment'];
        if (! Money::isValid($data['amount']) || Money::parse($data['amount']) <= 0) {
            $this->addError('payment.amount', __('Invalid amount.'));

            return;
        }
        $branch = $access->authorizeOperational((int) $access->currentOperational());
        $payments->receiveOnAccount(Customer::findOrFail($this->customerId), $branch, PaymentMethod::from($data['method']), Money::parse($data['amount']), [
            'uuid' => $this->paymentUuid,
            'reference' => $data['reference'] ?: null,
        ]);
        $this->paymentUuid = (string) Str::uuid();
        $this->payment = ['method' => 'cash', 'amount' => '', 'reference' => ''];
        $this->dispatch('toast', message: __('Payment recorded.'));
    }

    protected function exportPermission(): string
    {
        return 'customers.view';
    }

    protected function exportSpec(): array
    {
        $customer = Customer::findOrFail($this->customerId);

        if ($this->tab === 'statement') {
            abort_unless(auth()->user()->can('reports.financial') || auth()->user()->can('payments.record'), 403);
            $statement = app(CustomerLedger::class)->statement($customer);

            return [
                'title' => 'Customer statement',
                'meta' => array_filter([$customer->name, $customer->phone]),
                'columns' => [['Date'], ['Reference'], ['Description'], ['Debit', 'money'], ['Credit', 'money'], ['Balance', 'money']],
                'rows' => $this->statementRows($statement),
                'totals' => [null, null, __('Closing balance'), null, null, $statement['closing']],
            ];
        }

        $query = Sale::with('branch:id,code')->where('customer_id', $customer->id)
            ->whereIn('branch_id', app(BranchAccess::class)->allowedIds())
            ->where('status', '!=', SaleStatus::Draft->value)
            ->latest('sold_at');

        return [
            'title' => 'Invoices',
            'meta' => array_filter([$customer->name, $customer->phone]),
            'columns' => [['Invoice'], ['Date'], ['Branch'], ['Status'], ['Total', 'money'], ['Paid', 'money'], ['Balance', 'money']],
            'rows' => $this->exportRows($query, fn (Sale $s) => [
                $s->invoice_number, $s->sold_at?->format('Y-m-d H:i'), $s->branch?->code, $s->status->label(),
                $s->total, $s->paid_amount - $s->refunded_amount, $s->status->value === 'cancelled' ? 0 : $s->balanceDue(),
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

    public function render(CustomerLedger $ledger, BranchAccess $access)
    {
        $customer = Customer::findOrFail($this->customerId);
        $canFinance = auth()->user()->can('reports.financial') || auth()->user()->can('payments.record');

        $sales = Sale::with('branch:id,code')
            ->where('customer_id', $customer->id)
            ->whereIn('branch_id', $access->allowedIds())
            ->where('status', '!=', SaleStatus::Draft->value)
            ->latest('sold_at')->paginate(15);

        return view('livewire.customers.show', [
            'customer' => $customer,
            'totals' => $ledger->totals($customer),
            'sales' => $sales,
            'statement' => $this->tab === 'statement' && $canFinance ? $ledger->statement($customer) : null,
            'canFinance' => $canFinance,
            // history imported from the old Excel sheets (read-only)
            'legacy' => $this->tab === 'legacy' && auth()->user()->can('archive.view')
                ? LegacyRecord::with('branch:id,name,name_en')->where('customer_id', $customer->id)->orderByDesc('occurred_on')->limit(200)->get()
                : null,
            'legacyCount' => auth()->user()->can('archive.view') ? LegacyRecord::where('customer_id', $customer->id)->count() : 0,
        ])->title($customer->name);
    }
}
