<?php
// Fills the DEMO database (video-tutorials/demo.sqlite) with realistic sales/inventory data via the real services.
// Run: DB_DATABASE=<demo.sqlite> php -c video-tutorials/php.ini video-tutorials/seed-demo.php
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Inventory\Services\StockTransferService;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\ReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (app()->isProduction() || ! str_contains((string) config('database.connections.sqlite.database'), 'demo.sqlite')) {
    exit("Refusing: not the demo database.\n");
}

$step = function (string $name, callable $fn) {
    try { $r = $fn(); echo "ok   $name\n"; return $r; } catch (Throwable $e) { echo "FAIL $name: ".Str::limit($e->getMessage(), 200)."\n"; return null; }
};

require __DIR__.'/VideoDemoSeeder.php';
(new Database\Seeders\VideoDemoSeeder())->run();
auth()->login(User::where('email', 'admin@example.test')->first());
[$b1, $b2, $b3] = Branch::orderBy('id')->get()->all();
$products = Product::orderBy('id')->get();

$suppliers = $step('suppliers', fn () => collect([
    ['code' => 'SUP-001', 'name' => 'شركة النور للنظارات', 'company_name' => 'النور للاستيراد', 'phone' => '01012345601'],
    ['code' => 'SUP-002', 'name' => 'مصنع الشروق للعدسات', 'company_name' => 'الشروق', 'phone' => '01012345602'],
    ['code' => 'SUP-003', 'name' => 'الأمل لتجارة الإطارات', 'company_name' => 'الأمل', 'phone' => '01012345603'],
])->map(fn ($s) => Supplier::firstOrCreate(['code' => $s['code']], $s)));

$customers = $step('customers', fn () => collect([
    ['أحمد محمود', '01011110001'], ['منى السيد', '01011110002'], ['خالد إبراهيم', '01011110003'],
    ['سارة عادل', '01011110004'], ['محمد حسن', '01011110005'], ['هدى فاروق', '01011110006'],
])->map(fn ($c, $i) => Customer::firstOrCreate(['phone' => $c[1]], ['code' => sprintf('CUS-%04d', $i + 1), 'name' => $c[0], 'branch_id' => $b1->id, 'is_active' => true])));

// Purchase order received at the main branch, one confirmed, one draft.
$po = app(PurchaseService::class);
$step('purchase received', function () use ($po, $suppliers, $b1, $products) {
    $o = $po->saveDraft(['supplier_id' => $suppliers[0]->id, 'branch_id' => $b1->id, 'order_date' => now()->subDays(6)->toDateString(),
        'supplier_invoice_number' => 'INV-4471', 'lines' => [
            ['product_id' => $products[0]->id, 'quantity' => 10, 'unit_cost' => 16000],
            ['product_id' => $products[1]->id, 'quantity' => 8, 'unit_cost' => 17000],
        ]]);
    $po->confirm($o); $po->receive($o);
});
$step('purchase confirmed', function () use ($po, $suppliers, $b1, $products) {
    $o = $po->saveDraft(['supplier_id' => $suppliers[1]->id, 'branch_id' => $b1->id, 'order_date' => now()->subDay()->toDateString(),
        'lines' => [['product_id' => $products[2]->id, 'quantity' => 12, 'unit_cost' => 18000]]]);
    $po->confirm($o);
});
$step('purchase draft', fn () => $po->saveDraft(['supplier_id' => $suppliers[2]->id, 'branch_id' => $b1->id, 'order_date' => now()->toDateString(),
    'lines' => [['product_id' => $products[3]->id, 'quantity' => 6, 'unit_cost' => 19000]]]));

// Cash shift for the admin at the main branch (cash payments require an open shift).
$treasury = app(App\Modules\Treasury\Services\TreasuryService::class);
$step('cash shift', function () use ($treasury, $b1) {
    if (! $treasury->openShiftFor(auth()->id(), $b1->id)) {
        $treasury->openShift($treasury->defaultRegister($b1->id), 200000);
    }
});

$sales = app(SaleService::class);
$sell = function (int $days, ?Customer $c, array $items, float $paidShare, string $method = 'cash', array $extra = []) use ($sales, $b1) {
    $sale = $sales->complete(array_merge([
        'uuid' => (string) Str::uuid(), 'branch_id' => $b1->id, 'customer_id' => $c?->id,
        'items' => array_map(fn ($i) => ['product_id' => $i[0], 'quantity' => $i[1]], $items), 'payments' => [],
    ], $extra), ['sold_at' => now()->subDays($days)->setTime(11 + $days % 6, 15)]);
    $amount = (int) round($sale->total * $paidShare);
    if ($amount > 0) {
        $sale = $sales->addPayment($sale, ['method' => $method, 'amount' => $amount]);
    }
    return $sale;
};
$p = $products->pluck('id');
$made = [];
$made[] = $step('sale cash', fn () => $sell(6, $customers[0], [[$p[0], 1]], 1));
$made[] = $step('sale card', fn () => $sell(5, $customers[2], [[$p[1], 1], [$p[4], 1]], 1, 'card'));
$made[] = $step('sale instapay', fn () => $sell(4, $customers[3], [[$p[5], 2]], 1, 'instapay'));
$made[] = $step('sale partial', fn () => $sell(3, $customers[1], [[$p[2], 1], [$p[6], 1]], 0.5));
$made[] = $step('sale unpaid', fn () => $sell(2, $customers[4], [[$p[7], 1]], 0));
$made[] = $step('sale delivery', fn () => $sell(1, $customers[5], [[$p[8], 1]], 0.4, 'cash', ['deliver_later' => true, 'delivery_due_on' => now()->addDays(2)->toDateString()]));
$toCancel = $step('sale to cancel', fn () => $sell(2, $customers[0], [[$p[9], 1]], 1));
$step('cancel sale', fn () => $sales->cancel($toCancel, 'العميل غيّر رأيه'));
$toReturn = $step('sale to return', fn () => $sell(3, $customers[2], [[$p[10], 1], [$p[3], 1]], 1));
$step('return', function () use ($toReturn) {
    $rs = app(ReturnService::class);
    $item = $toReturn->items()->first();
    $ret = $rs->create($toReturn, [['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'good', 'disposition' => 'restock']], 'المقاس غير مناسب');
    $rs->complete($ret);
});
foreach ([[0, [[$p[0], 1]], 1, 'cash'], [0, [[$p[1], 1], [$p[2], 1]], 1, 'card'], [0, [[$p[11], 1]], 1, 'cash']] as $k => $d) {
    $made[] = $step('sale today '.$k, fn () => $sell($d[0], $customers[$k], $d[1], $d[2] ? 1 : 0, $d[3]));
}

// Stock operations: transfer in progress + received, a manual adjustment.
$transfers = app(StockTransferService::class);
$step('transfer in transit', function () use ($transfers, $b1, $b2, $p) {
    $t = $transfers->create($b1->id, $b2->id, [['product_id' => $p[4], 'quantity' => 2], ['product_id' => $p[5], 'quantity' => 1]], 'تغطية نقص في فرع الشمال');
    $transfers->approve($t); $transfers->dispatch($t);
});
$step('transfer received', function () use ($transfers, $b1, $b3, $p) {
    $t = $transfers->create($b1->id, $b3->id, [['product_id' => $p[6], 'quantity' => 2]]);
    $transfers->approve($t); $transfers->dispatch($t); $transfers->receive($t);
});
$step('transfer pending', fn () => $transfers->create($b1->id, $b2->id, [['product_id' => $p[7], 'quantity' => 1]]));
$step('stock adjust', fn () => app(InventoryService::class)->adjust($b1->id, $p[8], -1, 'تالف', 'عدسة مكسورة أثناء الفحص'));
echo "done\n";
