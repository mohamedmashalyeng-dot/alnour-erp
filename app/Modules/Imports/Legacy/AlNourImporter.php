<?php

namespace App\Modules\Imports\Legacy;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\Money;
use App\Modules\Customers\Models\Customer;
use App\Modules\Imports\Models\LegacyRecord;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Optical\Models\Prescription;
use App\Modules\Optical\Services\PrescriptionService;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One-off migration of Al Nour Optical's Excel workbooks (extracted to JSON by WorkbookExtractor):
 *
 *  - branches (Oscar, Stadium/Tanta, Souq active; the old main branch closed),
 *  - suppliers and brands, products with their current stock per branch (opening stock),
 *  - customers (one per phone number) and their prescriptions,
 *  - everything else (old invoices, deliveries, expenses, supplier withdrawals, lens orders) as read-only
 *    archive rows: most old invoices carry no amounts, so nothing is posted to sales, stock or accounts.
 *
 * Products go through ProductService, stock through InventoryService, prescriptions through
 * PrescriptionService. Every step is idempotent: re-running it skips what already exists.
 */
class AlNourImporter
{
    /** Old sheet name → branch key. */
    public const INVOICES = ['الفواتير(1)' => 'main', 'الفواتير(01)' => 'oscar', 'الفواتير طنطا(2)' => 'tanta', 'فواتير السوق(3)' => 'souq'];
    public const DELIVERIES = ['التسليمات(1)' => 'main', 'التسليمات(01)' => 'oscar', 'تسليمات طنطا(2)' => 'tanta', 'تسليمات السوق(3)' => 'souq'];
    public const EXPENSES = ['المصاريف(1)' => 'main', 'المصاريف(01)' => 'oscar', 'مصاريف طنطا(2)' => 'tanta', 'مصاريف السوق(3)' => 'souq'];
    /** sheet → [supplier, branch key|null] */
    public const SUPPLIER_SHEETS = [
        'اليسر طنطا' => ['اليسر', 'tanta'], 'اليسرالزيات' => ['اليسر', 'oscar'],
        'ال هاشم الزيات' => ['آل هاشم', 'oscar'], 'مسحوبات ال هاشم' => ['آل هاشم', null],
        'مسحوبات النور' => ['النور', null],
    ];
    public const LENS_ORDERS = 'كشف حساب العدسات';
    public const INVENTORY = ['الفرع التاني' => 'oscar', 'الفرع التالت طنطا' => 'tanta', 'فرع السوق' => 'souq'];
    /** Sheets deliberately not imported (personal accounts / formulas only). */
    public const SKIPPED = ['صافي الحساب(1)', 'صافي الحساب(01)', 'صافي حساب طنطا(2)', 'صافي حساب السوق(3)', 'الخصم', 'تقفيل الفروع', 'توضيب الشقه'];

    public const BRANCHES = [
        'oscar' => ['code' => 'OSC', 'name' => 'فرع أوسكار', 'city' => 'كفر الزيات', 'address' => 'كفرالزيات - ميدان اوسكار - بجوار فرع اتصالات - امام كريز', 'phone' => '040 2535026', 'active' => true],
        'tanta' => ['code' => 'TNT', 'name' => 'فرع الاستاد - طنطا', 'city' => 'طنطا', 'address' => 'طنطا - شارع الاستاد - امام حلويات دهب', 'phone' => '040 3576432', 'active' => true],
        'souq' => ['code' => 'SUQ', 'name' => 'فرع السوق', 'city' => 'كفر الزيات', 'address' => null, 'phone' => null, 'active' => true],
        'main' => ['code' => 'MAIN', 'name' => 'الفرع الرئيسي (قديم)', 'city' => null, 'address' => null, 'phone' => null, 'active' => false],
    ];

    private const GENERIC_NAMES = ['عميل', '*', '-', 'زبون', '.'];

    /** @var array<string, Branch> */
    private array $branches = [];
    /** @var array<string, Supplier> */
    private array $suppliers = [];
    /** @var array<string, int> phone → customer id */
    private array $customerByPhone = [];
    /** @var array<string, int> branch|name → customer id (customers without a phone) */
    private array $customerByName = [];
    /** @var array<string, int> branch|invoice no → customer id (to link deliveries) */
    private array $invoiceCustomer = [];
    /** @var array<string, array<string, int>> */
    public array $report = [];
    /** @var list<string> */
    public array $warnings = [];

    public function __construct(
        private ProductService $products,
        private InventoryService $inventory,
        private PrescriptionService $prescriptions,
        private AuditLogger $audit,
    ) {}

    // ------------------------------------------------------------------ entry point

    /**
     * @param  array<string, array>  $sheets  sheet name → extracted sheet (from both workbooks)
     */
    public function run(array $sheets, ?callable $log = null): array
    {
        Gate::authorize('imports.manage');
        $log ??= fn () => null;

        $this->branches($log);
        $this->suppliersFrom($sheets);
        $log('products & stock…');
        foreach (self::INVENTORY as $sheet => $branch) {
            if (isset($sheets[$sheet])) {
                $this->productsAndStock($sheets[$sheet], $branch);
            }
        }
        $log('customers, prescriptions & old invoices…');
        foreach (self::INVOICES as $sheet => $branch) {
            if (isset($sheets[$sheet])) {
                $this->invoices($sheets[$sheet], $branch);
            }
        }
        $log('deliveries, expenses, suppliers, lens orders…');
        foreach (self::DELIVERIES as $sheet => $branch) {
            if (isset($sheets[$sheet])) {
                $this->deliveries($sheets[$sheet], $branch);
            }
        }
        foreach (self::EXPENSES as $sheet => $branch) {
            if (isset($sheets[$sheet])) {
                $this->expenses($sheets[$sheet], $branch);
            }
        }
        foreach (self::SUPPLIER_SHEETS as $sheet => [$supplier, $branch]) {
            if (isset($sheets[$sheet])) {
                $this->supplierWithdrawals($sheets[$sheet], $supplier, $branch);
            }
        }
        if (isset($sheets[self::LENS_ORDERS])) {
            $this->lensOrders($sheets[self::LENS_ORDERS]);
        }
        foreach (array_keys($sheets) as $name) {
            if (in_array($name, self::SKIPPED, true)) {
                $this->count('skipped sheets', $name);
            }
        }

        $this->audit->log('imports.legacy_alnour', null, [], ['report' => $this->report]);

        return $this->report;
    }

    // ------------------------------------------------------------------ master data

    private function branches(callable $log): void
    {
        foreach (self::BRANCHES as $key => $b) {
            $branch = Branch::firstOrNew(['code' => $b['code']]);
            if (! $branch->exists) {
                $branch->fill(['name' => $b['name'], 'city' => $b['city'], 'address' => $b['address'], 'phone' => $b['phone'], 'is_active' => $b['active']]);
                $branch->save();
                $this->count('branches', 'created');
            }
            $this->branches[$key] = $branch;
        }
        $log('branches ready');
    }

    private function supplierNamed(?string $name): ?Supplier
    {
        $name = trim((string) $name);
        if ($name === '' || in_array($name, self::GENERIC_NAMES, true)) {
            return null;
        }
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
        if (! isset($this->suppliers[$key])) {
            $this->suppliers[$key] = Supplier::firstOrCreate(['name' => $name], ['is_active' => true, 'notes' => 'مستورد من شيتات النور']);
            if ($this->suppliers[$key]->wasRecentlyCreated) {
                $this->count('suppliers', 'created');
            }
        }

        return $this->suppliers[$key];
    }

    private function suppliersFrom(array $sheets): void
    {
        foreach (self::SUPPLIER_SHEETS as [$supplier]) {
            $this->supplierNamed($supplier);
        }
    }

    // ------------------------------------------------------------------ products & stock

    /**
     * Each inventory row is one product (its code is the model). Rows sharing a code, colour and size are the
     * same product; the same product in another branch only gets stock there. Current stock = the stocked
     * quantity ("المخزن") minus everything sold in the daily columns.
     */
    private function productsAndStock(array $sheet, string $branchKey): void
    {
        $branch = $this->branches[$branchKey];
        $lines = [];
        foreach ($sheet['rows'] as $r) {
            $code = $this->text($r['الكود'] ?? null);
            if ($code === null) {
                continue;
            }
            $stocked = $this->number($r['المخزن'] ?? null) ?? 0;
            $remaining = (int) round($stocked - ($r['_sold'] ?? 0));
            try {
                $product = $this->productFor($r, $code, $remaining > 0);
            } catch (ValidationException $e) {
                $this->warn("{$sheet['sheet']} row {$r['_row']}: ".collect($e->errors())->flatten()->first());

                continue;
            }
            if ($remaining > 0) {
                $lines[$product->id] = ($lines[$product->id] ?? 0) + $remaining;
            } elseif ($remaining < 0) {
                $this->count('products', 'sold more than stocked (stock set to 0)');
            }
        }
        if ($lines) {
            // InventoryService::recordOpeningStock is idempotent per branch+product (opening stock is recorded once)
            $existing = DB::table('inventory_transactions')->where('branch_id', $branch->id)->where('type', 'opening')->pluck('product_id')->all();
            $todo = array_diff_key($lines, array_flip($existing));
            foreach (array_chunk($todo, 200, true) as $chunk) {
                $this->inventory->recordOpeningStock($branch->id, collect($chunk)->map(fn ($q, $id) => ['product_id' => $id, 'quantity' => $q])->values()->all(),
                    'رصيد افتتاحي من شيت الجرد ('.$sheet['sheet'].')');
                $this->count('stock', 'units in '.$branchKey, array_sum($chunk));
                $this->count('stock', 'products with stock in '.$branchKey, count($chunk));
            }
        }
    }

    /** @var array<string, int> */
    private array $productKeys = [];

    /**
     * Sold-out pieces are kept (old invoices refer to their codes) but inactive, so they stay out of the
     * POS and the website; a piece that has stock in any branch is active.
     */
    private function productFor(array $r, string $code, bool $inStock): Product
    {
        $color = $this->text($r['وصف اللون'] ?? $r['اللون'] ?? null);
        $size = $this->text($r['الحجم'] ?? null);
        $key = mb_strtolower($code.'|'.$color.'|'.$size);
        $id = $this->productKeys[$key] ?? Product::where('model', $code)->where('color', $color)->where('size', $size)->value('id');
        if ($id) {
            $this->productKeys[$key] = $id;
            $product = Product::findOrFail($id);
            if ($inStock && ! $product->is_active) {
                $this->products->setActive($product, true);
            }

            return $product;
        }

        $map = ProductMapper::map($r, $code);
        $brand = $map['brand'] ? Brand::firstOrCreate(['name' => $map['brand']], ['is_active' => true]) : null;
        $supplier = $this->supplierNamed($map['supplier']);
        $sku = preg_match('/^[A-Za-z0-9\-_.\/]+$/', $code) && ! Product::where('sku', $code)->exists() ? $code : null;
        $product = $this->products->create([
            'name' => $map['name'], 'sku' => $sku, 'product_type' => $map['type'], 'brand_id' => $brand?->id, 'supplier_id' => $supplier?->id,
            'model' => mb_substr($code, 0, 100), 'color' => $color ? mb_substr($color, 0, 64) : null, 'size' => $size ? mb_substr($size, 0, 32) : null,
            'frame_type' => $map['frame_type'], 'frame_material' => $map['frame_material'], 'gender' => $map['gender'],
            'purchase_price' => Money::toDecimal($map['purchase']), 'selling_price' => Money::toDecimal($map['selling']),
            'description' => $map['description'], 'track_stock' => true, 'is_active' => $inStock,
        ]);
        $this->count('products', $inStock ? 'created (in stock)' : 'created (sold out, inactive)');

        return Product::findOrFail($this->productKeys[$key] = $product->id);
    }

    // ------------------------------------------------------------------ customers, prescriptions, invoices

    private function invoices(array $sheet, string $branchKey): void
    {
        $branch = $this->branches[$branchKey];
        $records = [];
        foreach ($sheet['rows'] as $r) {
            $name = $this->text($r['اسم العميل'] ?? null);
            $op = $this->text($r['العمليه'] ?? null);
            if ($name === null && $op === null && $this->number($r['الحساب'] ?? null) === null) {
                continue;
            }
            $date = $this->date($r['التاريخ'] ?? null);
            $phone = $this->phone($r['رقم التليفون'] ?? null);
            $rxText = $this->text($r['الكشف'] ?? null);
            $rx = $rxText ? PrescriptionParser::parse($rxText) : null;
            $customerId = $this->customerFor($name, $phone, $branch, $date, needed: $rx !== null);
            $doctor = $this->text($r['الدكتور'] ?? null);

            if ($customerId && $rx && $date) {
                $this->prescriptionFor($customerId, $branch, $date, $rx, $doctor, $sheet['sheet'], $r['_row']);
            }

            $amount = $this->money($r['الحساب'] ?? null);
            $paid = $this->money($r['الدفعه'] ?? null);
            $ref = $this->text($r['الفاتوره'] ?? null);
            if ($ref && $customerId) {
                $this->invoiceCustomer[$branchKey.'|'.$ref] = $customerId;
            }
            $records[] = $this->record('invoice', $sheet['sheet'], $r['_row'], [
                'branch_id' => $branch->id, 'occurred_on' => $date, 'reference' => $ref ? mb_substr($ref, 0, 32) : null,
                'customer_id' => $customerId, 'party_name' => $name, 'phone' => $phone ?? $this->rawPhone($r['رقم التليفون'] ?? null),
                'amount' => $amount, 'paid' => $paid, 'remaining' => $amount !== null && $paid !== null ? $amount - $paid : null,
                'operation' => $op, 'frame_code' => $this->clip($this->text($r['كود الفريم'] ?? null), 64),
                'lenses' => $this->text($r['العدسات'] ?? null), 'lens_quality' => $this->clip($this->text($r['النوعيه'] ?? null), 64),
                'doctor' => $doctor, 'prescription_text' => $this->clip($rxText, 255), 'payment_method' => $this->clip($this->text($r['الدفع'] ?? null), 64),
                'details' => $this->joinText([$r['ملاحظه'] ?? null, isset($r['باقي التسليمات']) ? 'باقي التسليمات: '.$r['باقي التسليمات'] : null]),
            ]);
        }
        $this->insertRecords($records, 'old invoices');
    }

    private function customerFor(?string $name, ?string $phone, Branch $branch, ?string $date, bool $needed): ?int
    {
        $clean = $this->personName($name);
        if ($phone) {
            if (! isset($this->customerByPhone[$phone])) {
                $c = Customer::where('phone', $phone)->first();
                if (! $c) {
                    $c = Customer::create(['name' => $clean ?? 'عميل '.$phone, 'phone' => $phone, 'branch_id' => $branch->id, 'is_active' => true,
                        'notes' => 'مستورد من شيت فواتير '.$branch->name, 'created_by' => auth()->id()]);
                    $this->count('customers', 'created');
                }
                $this->customerByPhone[$phone] = $c->id;
            } elseif ($clean) {
                // keep the latest name written for this phone
                Customer::whereKey($this->customerByPhone[$phone])->update(['name' => $clean]);
            }

            return $this->customerByPhone[$phone];
        }
        // no phone: only worth a customer record when there is a prescription to keep, and a real name
        if (! $needed || $clean === null) {
            return null;
        }
        $key = $branch->id.'|'.$clean;
        if (! isset($this->customerByName[$key])) {
            $c = Customer::create(['name' => $clean, 'phone' => null, 'branch_id' => $branch->id, 'is_active' => true,
                'notes' => 'مستورد من شيت فواتير '.$branch->name.' (بدون رقم تليفون)', 'created_by' => auth()->id()]);
            $this->customerByName[$key] = $c->id;
            $this->count('customers', 'created without phone');
        }

        return $this->customerByName[$key];
    }

    /** @var array<string, true> */
    private array $rxSeen = [];

    private function prescriptionFor(int $customerId, Branch $branch, string $date, array $rx, ?string $doctor, string $sheet, int $row): void
    {
        $key = $customerId.'|'.$date.'|'.json_encode($rx);
        if (isset($this->rxSeen[$key])) {
            return;
        }
        $this->rxSeen[$key] = true;
        $exists = Prescription::where('customer_id', $customerId)->where('examined_on', $date)->where('source', 'legacy_import')
            ->where('od_sph', $rx['od_sph'])->where('os_sph', $rx['os_sph'])->exists();
        if ($exists) {
            return;
        }
        try {
            $this->prescriptions->importLegacy(Customer::findOrFail($customerId), $branch->id, $date, $rx, $doctor ? mb_substr($doctor, 0, 255) : null);
            $this->count('prescriptions', 'imported');
        } catch (ValidationException $e) {
            $this->count('prescriptions', 'kept as text only (values outside the allowed ranges)');
        }
    }

    private function deliveries(array $sheet, string $branchKey): void
    {
        $branch = $this->branches[$branchKey];
        $records = [];
        foreach ($sheet['rows'] as $r) {
            $name = $this->text($r['الاسم'] ?? null);
            $amount = $this->money($r['الباقي'] ?? null);
            if ($name === null && $amount === null) {
                continue;
            }
            $ref = $this->text($r['الفاتوره'] ?? null);
            $records[] = $this->record('delivery', $sheet['sheet'], $r['_row'], [
                'branch_id' => $branch->id, 'occurred_on' => $this->date($r['تاريخ التسليم'] ?? null), 'reference' => $ref ? mb_substr($ref, 0, 32) : null,
                'customer_id' => $ref ? ($this->invoiceCustomer[$branchKey.'|'.$ref] ?? null) : null, 'party_name' => $name,
                'amount' => $amount, 'paid' => $amount, 'payment_method' => isset($r['فيزا']) ? 'فيزا' : null,
                'details' => $this->joinText([$r['ملاحظات'] ?? null]),
            ]);
        }
        $this->insertRecords($records, 'deliveries');
    }

    private function expenses(array $sheet, string $branchKey): void
    {
        $branch = $this->branches[$branchKey];
        $records = [];
        foreach ($sheet['rows'] as $r) {
            $amount = $this->money($r['المصاريف'] ?? null);
            $details = $this->text($r['التفاصيل'] ?? null);
            if ($amount === null && $details === null) {
                continue;
            }
            $records[] = $this->record('expense', $sheet['sheet'], $r['_row'], [
                'branch_id' => $branch->id, 'occurred_on' => $this->date($r['التاريخ'] ?? null), 'amount' => $amount,
                'details' => $details, 'payment_method' => $this->clip($this->text($r['الخزنه'] ?? null), 64),
                'operation' => $this->text($r['الوجهه'] ?? null),
            ]);
        }
        $this->insertRecords($records, 'expenses');
    }

    private function supplierWithdrawals(array $sheet, string $supplierName, ?string $branchKey): void
    {
        $supplier = $this->supplierNamed($supplierName);
        $records = [];
        foreach ($sheet['rows'] as $r) {
            $item = $this->text($r['الصنف'] ?? null);
            $qty = $this->number($r['الكميه'] ?? null);
            $unit = $this->number($r['سعر الوحده'] ?? null);
            $payment = $this->money($r['الدفعات'] ?? null);
            if ($item === null && $payment === null) {
                continue; // totals rows, blanks
            }
            $total = null;
            if ($qty !== null && $unit !== null) {
                $pct = preg_match('/\*\s*(\d{1,3})%/', (string) ($r['اجمالي'] ?? ''), $m) ? ((int) $m[1]) / 100 : 1;
                $total = Money::parse(number_format($qty * $unit * $pct, 2, '.', ''));
            } elseif (($v = $this->money($r['اجمالي'] ?? null)) !== null) {
                $total = $v;
            }
            $branch = $branchKey;
            if (isset($r['الفرع'])) {
                $branch = str_contains((string) $r['الفرع'], 'طنطا') ? 'tanta' : 'oscar';
            }
            $records[] = $this->record('supplier_withdrawal', $sheet['sheet'], $r['_row'], [
                'branch_id' => $branch ? $this->branches[$branch]->id : null, 'occurred_on' => $this->date($r['التاريخ'] ?? null),
                'supplier_id' => $supplier?->id, 'party_name' => $supplierName, 'quantity' => $qty,
                'operation' => $this->joinText([$r['النوع'] ?? null, $item], ' '), 'amount' => $total, 'paid' => $payment,
                'details' => $unit !== null ? 'سعر الوحدة '.$unit : null,
            ]);
        }
        $this->insertRecords($records, 'supplier withdrawals');
    }

    private function lensOrders(array $sheet): void
    {
        $records = [];
        foreach ($sheet['rows'] as $r) {
            $type = $this->text($r['النوع'] ?? null);
            if ($type === null) {
                continue;
            }
            $price = $this->money($r['الحساب'] ?? null);
            $fitting = $this->money($r['سعر التركيب'] ?? null);
            $company = $this->text($r['الشركه'] ?? null);
            $records[] = $this->record('lens_order', $sheet['sheet'], $r['_row'], [
                'occurred_on' => $this->date($r['التاريخ'] ?? null), 'reference' => $this->clip($this->text($r['الوصل'] ?? null), 32),
                'supplier_id' => $this->supplierNamed($company)?->id, 'party_name' => $company, 'operation' => $type,
                'prescription_text' => $this->clip($this->text($r['الكشف'] ?? null), 255),
                'amount' => $price !== null || $fitting !== null ? (int) $price + (int) $fitting : null,
                'details' => $this->joinText([isset($r['تاريخ الوصول']) ? 'وصل: '.$this->date($r['تاريخ الوصول']) : null, $fitting !== null ? 'تركيب: '.Money::toDecimal($fitting) : null]),
            ]);
        }
        $this->insertRecords($records, 'lens orders');
    }

    // ------------------------------------------------------------------ helpers

    private function record(string $kind, string $sheet, int $row, array $data): array
    {
        return $data + ['kind' => $kind, 'source_sheet' => mb_substr($sheet, 0, 64), 'source_row' => $row, 'created_at' => now(),
            'branch_id' => null, 'occurred_on' => null, 'reference' => null, 'customer_id' => null, 'supplier_id' => null, 'party_name' => null,
            'phone' => null, 'amount' => null, 'paid' => null, 'remaining' => null, 'quantity' => null, 'operation' => null, 'frame_code' => null,
            'lenses' => null, 'lens_quality' => null, 'doctor' => null, 'prescription_text' => null, 'payment_method' => null, 'details' => null];
    }

    private function insertRecords(array $records, string $label): void
    {
        $columns = array_keys($this->record('x', 'x', 0, []));
        $new = 0;
        foreach (array_chunk($records, 300) as $chunk) {
            $chunk = array_map(fn ($r) => array_merge(array_fill_keys($columns, null), array_intersect_key($r, array_flip($columns))), $chunk);
            $new += LegacyRecord::query()->insertOrIgnore($chunk);
        }
        $this->count('archive', $label, $new);
    }

    private function count(string $group, string $label, int $by = 1): void
    {
        $this->report[$group][$label] = ($this->report[$group][$label] ?? 0) + $by;
    }

    private function warn(string $message): void
    {
        $this->warnings[] = $message;
        $this->count('warnings', 'rows not imported');
    }

    private function text(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $v));
        if ($s === '' || $s === '*' || str_starts_with($s, '=')) {
            return null;
        }

        return $s;
    }

    private function clip(?string $s, int $max): ?string
    {
        return $s === null ? null : mb_substr($s, 0, $max);
    }

    private function joinText(array $parts, string $glue = ' — '): ?string
    {
        $parts = array_values(array_filter(array_map(fn ($p) => $this->text($p), $parts)));

        return $parts ? implode($glue, $parts) : null;
    }

    /** Numbers, and simple formulas such as "=105+280" (no cell references). */
    public function number(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return (float) $s;
        }
        if (preg_match('/^=\s*([\d+\-*\/(). ]+)$/', $s, $m) && preg_match('/\d/', $m[1])) {
            return ArithmeticEvaluator::evaluate($m[1]);
        }

        return null;
    }

    private function money(mixed $v): ?int
    {
        $n = $this->number($v);

        return $n === null ? null : Money::parse(number_format($n, 2, '.', ''));
    }

    private function date(mixed $v): ?string
    {
        $s = trim((string) $v);
        if (! preg_match('/^(\d{4})-\d{2}-\d{2}$/', $s, $m)) {
            return null;
        }

        return $m[1] >= 2015 && $s <= now()->addDay()->toDateString() ? $s : null;
    }

    /** Egyptian numbers → digits only ("012-78784751" → "01278784751"). */
    public function phone(mixed $v): ?string
    {
        $d = preg_replace('/\D/', '', (string) $v);
        if (str_starts_with($d, '0020')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '20') && strlen($d) === 12) {
            $d = '0'.substr($d, 2);
        }
        if (strlen($d) === 10 && str_starts_with($d, '1')) {
            $d = '0'.$d;
        }

        return preg_match('/^01[0125]\d{8}$/', $d) || preg_match('/^0[2-9]\d{7,8}$/', $d) ? $d : null;
    }

    private function rawPhone(mixed $v): ?string
    {
        $s = $this->text($v);

        return $s ? mb_substr($s, 0, 32) : null;
    }

    private function personName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $n = trim(preg_replace('/^(ا|أ)\s*\.\s*/u', '', $name));

        return $n === '' || in_array($n, self::GENERIC_NAMES, true) || mb_strlen($n) < 2 ? null : mb_substr($n, 0, 255);
    }
}
