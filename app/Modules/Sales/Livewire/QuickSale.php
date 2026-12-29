<?php

namespace App\Modules\Sales\Livewire;

use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Services\TaxCalculator;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Inventory;
use App\Modules\Optical\Models\Prescription;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Sales\Livewire\Concerns\LoadsCustomerPanel;
use App\Modules\Sales\Livewire\Concerns\WithCustomItems;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Support\CustomItem;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One-page scan-and-sell screen: scan the glasses (beep), fill in the customer, pick how they paid,
 * done. Everything goes through SaleService, exactly like the full POS: prices, tax, stock and
 * permissions are re-validated on the server, the cart here is only a list of product ids and quantities.
 */
#[Title('Quick sale')]
#[Layout('layouts.app')]
class QuickSale extends Component
{
    use LoadsCustomerPanel, WithCustomItems;

    /** Idempotency key of the sale being built; regenerated for every new sale. */
    #[Locked]
    public string $uuid = '';

    #[Locked]
    public ?int $branchId = null;

    /** @var array<string, array{product_id:int, name:string, sku:string, price:int, qty:int, track:bool, custom?:bool}> Free lines have keys c1, c2, ... */
    public array $cart = [];

    public string $scan = '';

    public string $name = '';

    public string $phone = '';

    public string $method = 'cash';

    public string $notes = '';

    /** Active prescription of the (existing) customer this invoice is made for. */
    public ?int $prescriptionId = null;

    /** The glasses are made in the lab and handed over later (they then appear on the Deliveries page). */
    public bool $deliverLater = false;

    public string $deliveryDueOn = '';

    #[Locked]
    public ?int $lastSaleId = null;

    public function mount(BranchAccess $access): void
    {
        $this->authorize('sales.create');
        $this->branchId = $access->currentOperational();
        abort_unless($this->branchId, 403, __('No branch assigned.'));
        $this->uuid = (string) Str::uuid();
    }

    /** A scanner types the code and presses Enter. */
    public function scanCode(): void
    {
        $code = trim($this->scan);
        $this->scan = '';
        if ($code === '') {
            return;
        }
        $this->resetErrorBag();
        $product = Product::query()->where('is_active', true)->where('sku', '!=', CustomItem::SKU)
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', $code)->orWhere('qr_code', $code))
            ->first();
        if (! $product) {
            $this->addError('scan', __('No product found for :code.', ['code' => $code]));
            $this->dispatch('pos-beep', ok: false);

            return;
        }

        // Scanning after a finished sale starts the next one.
        $this->lastSaleId = null;
        $key = (string) $product->id;
        if (isset($this->cart[$key])) {
            $this->cart[$key]['qty']++;
        } else {
            $this->cart[$key] = [
                'product_id' => $product->id, 'name' => $product->displayName(), 'sku' => $product->sku,
                'price' => $product->selling_price, 'qty' => 1, 'track' => $product->track_stock,
            ];
        }
        $this->dispatch('pos-beep', ok: true);
    }

    /** The "+" button: a free line with any description and price. */
    public function addCustomItem(): void
    {
        $this->authorize('sales.create');
        $item = $this->readCustomItem();
        $this->lastSaleId = null;
        $this->cart[$this->nextCustomKey()] = [
            'product_id' => $this->customProductId(), 'name' => $item['name'], 'sku' => '',
            'price' => $item['price'], 'qty' => 1, 'track' => false, 'custom' => true,
        ];
        $this->custom = ['name' => '', 'price' => ''];
        $this->showCustom = false;
        $this->resetErrorBag();
    }

    public function increment(string $key): void
    {
        if (isset($this->cart[$key])) {
            $this->cart[$key]['qty'] = min(10000, $this->cart[$key]['qty'] + 1);
        }
    }

    public function decrement(string $key): void
    {
        if (isset($this->cart[$key]) && --$this->cart[$key]['qty'] < 1) {
            unset($this->cart[$key]);
        }
    }

    public function remove(string $key): void
    {
        unset($this->cart[$key]);
    }

    /** A known phone number brings up the customer's name. */
    public function updatedPhone(): void
    {
        $customer = $this->customerByPhone();
        if ($customer && trim($this->name) === '') {
            $this->name = $customer->name;
        }
        // A prescription belongs to one customer: forget the choice when the phone changes.
        $this->prescriptionId = null;
    }

    /** Prescription glasses are made in the lab: linking a prescription suggests a later delivery. */
    public function updatedPrescriptionId($value): void
    {
        if ($value) {
            $this->deliverLater = true;
        }
    }

    public function newSale(): void
    {
        $this->cart = [];
        $this->showCustom = false;
        $this->custom = ['name' => '', 'price' => ''];
        $this->name = $this->phone = $this->notes = '';
        $this->method = 'cash';
        $this->prescriptionId = null;
        $this->deliverLater = false;
        $this->deliveryDueOn = '';
        $this->lastSaleId = null;
        $this->scan = '';
        $this->resetErrorBag();
        $this->uuid = (string) Str::uuid();
    }

    public function complete(SaleService $sales): void
    {
        $this->authorize('sales.create');
        if ($this->cart === []) {
            $this->addError('cart', __('The cart is empty.'));

            return;
        }
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'method' => ['required', 'in:'.implode(',', PaymentMethod::valuesOf(self::methods()))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'deliveryDueOn' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $customer = $this->customerByPhone();
        $existing = (bool) $customer;
        if (! $customer) {
            $this->authorize('customers.manage');
            $customer = Customer::create(['name' => trim($this->name), 'phone' => trim($this->phone), 'branch_id' => $this->branchId, 'created_by' => auth()->id()]);
        }

        $total = $this->totals()['total'];
        $sale = $sales->complete([
            'uuid' => $this->uuid,
            'branch_id' => (int) $this->branchId,
            'customer_id' => $customer->id,
            'discount' => 0,
            'redeem_points' => null,
            'prescription_id' => $this->prescriptionId && $existing ? $this->prescriptionId : null,
            'deliver_later' => $this->deliverLater,
            'delivery_due_on' => $this->deliverLater && $this->deliveryDueOn !== '' ? $this->deliveryDueOn : null,
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
            'items' => array_map(fn ($l) => ! empty($l['custom'])
                ? ['custom_name' => $l['name'], 'unit_price' => (int) $l['price'], 'quantity' => (int) $l['qty'], 'discount' => 0]
                : ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['qty'], 'discount' => 0], array_values($this->cart)),
            'payments' => $total > 0 ? [array_filter([
                'method' => $this->method,
                'amount' => $total,
                'tendered' => $this->method === 'cash' ? $total : null,
            ], fn ($v) => $v !== null)] : [],
        ]);

        $id = $sale->id;
        $this->newSale();
        $this->lastSaleId = $id;
        $this->dispatch('toast', message: __('Invoice :number completed.', ['number' => $sale->invoice_number]));
        $this->dispatch('pos-focus-scan');
    }

    /** @return list<PaymentMethod> */
    public static function methods(): array
    {
        return Pos::methods();
    }

    private function customerByPhone(): ?Customer
    {
        $phone = trim($this->phone);

        return $phone === '' ? null : Customer::where('phone', $phone)->first();
    }

    /** Preview totals; the server recalculates authoritatively on completion. */
    public function totals(): array
    {
        $calc = app(TaxCalculator::class);
        $lines = [];
        foreach ($this->cart as $line) {
            $lines[] = [
                'quantity' => max(1, (int) $line['qty']),
                'unit_price' => (int) $line['price'],
                'discount' => 0,
                'tax_rate_bp' => $calc->rateFor(Product::find($line['product_id'])),
            ];
        }
        if ($lines === []) {
            return ['subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0, 'total' => 0, 'lines' => []];
        }

        return $calc->calculate($lines, 0, $calc->pricesIncludeTax());
    }

    public function render(BranchAccess $access)
    {
        $ids = array_column($this->cart, 'product_id');
        $existing = $this->customerByPhone();

        return view('livewire.sales.quick-sale', $this->customerPanel($existing && auth()->user()->can('customers.view') ? $existing : null) + [
            'prescriptionId' => $this->prescriptionId,
            'showExam' => false,
            'canAddExam' => false,
            'branch' => Branch::find($this->branchId),
            'methods' => self::methods(),
            'totals' => $this->totals(),
            'stock' => $ids ? Inventory::where('branch_id', $this->branchId)->whereIn('product_id', $ids)->get()->keyBy('product_id') : collect(),
            'existingCustomer' => $existing && auth()->user()->can('customers.view') ? $existing : null,
            'prescriptions' => $existing && auth()->user()->can('prescriptions.view')
                ? Prescription::where('customer_id', $existing->id)->where('status', 'active')
                    ->where('expires_on', '>=', today()->toDateString())->latest('examined_on')->get(['id', 'number', 'examined_on', 'type'])
                : collect(),
            'lastSale' => $this->lastSaleId ? Sale::find($this->lastSaleId) : null,
        ]);
    }
}
